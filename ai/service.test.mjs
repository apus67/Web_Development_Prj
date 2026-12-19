import test from 'node:test';
import assert from 'node:assert/strict';
import {once} from 'node:events';
import {createServer,normalize} from './service.mjs';
const vector=Array.from({length:384},(_,i)=>i===0?1:0);
async function serverTest(fn,encoder=async()=>vector){
 const server=createServer(encoder,'test-only-local-secret');
 server.listen(0,'127.0.0.1');await once(server,'listening');
 const url='http://127.0.0.1:'+server.address().port;
 const post=(id,texts=['text'],kind='student')=>fetch(url+'/embed',{method:'POST',headers:{Authorization:'Bearer test-only-local-secret','Content-Type':'application/json'},body:JSON.stringify({texts,kind,user_id:id})});
 try{await fn({url,post})}finally{server.closeAllConnections();await new Promise(resolve=>server.close(resolve))}
}
test('normalization removes email and phone from model text',()=>{
 const text=normalize('  Máy chiếu  private@example.com  0912345678 ');
 assert(!text.includes('private@example.com'));assert(!text.includes('0912345678'));
 assert.equal(normalize('ma\u0301y'),'máy');
});
test('loopback transport requires token and bounded payload',()=>serverTest(async({url,post})=>{
 assert.equal((await fetch(url+'/health')).status,403);
 assert.equal((await post(1,Array(202).fill('x'))).status,400);
 assert.equal((await post(1,[12])).status,400);
 assert.equal((await post(1,['x'.repeat(4001)])).status,400);
 assert.equal((await post(1)).status,200);
}));
test('student quota limits the thirteenth request in a minute',()=>serverTest(async({post})=>{
 for(let i=0;i<12;i++)assert.equal((await post(2)).status,200);
 assert.equal((await post(2)).status,429);
 assert.equal((await post(3)).status,200);
}));
test('timed-out jobs retain slots until underlying inference ends',async()=>{
 let release;const barrier=new Promise(resolve=>release=resolve);
 await serverTest(async({post})=>{
  try{
   const one=post(10),two=post(11);
   await new Promise(r=>setTimeout(r,100));
   assert.equal((await post(12)).status,429);
   assert.equal((await post(10)).status,429);
   assert.equal((await one).status,503);assert.equal((await two).status,503);
   assert.equal((await post(12)).status,429);
  }finally{release()}
  await new Promise(r=>setTimeout(r,30));
  assert.equal((await post(12)).status,200);
 },async()=>{await barrier;return vector});
});
test('admin admits only one job and releases after completion',async()=>{
 let release;const barrier=new Promise(resolve=>release=resolve);
 await serverTest(async({post})=>{
  const first=post(20,['x'],'admin');await new Promise(r=>setTimeout(r,100));
  assert.equal((await post(21,['y'],'admin')).status,429);
  release();assert.equal((await first).status,200);
  assert.equal((await post(21,['y'],'admin')).status,200);
 },async()=>{await barrier;return vector});
});

