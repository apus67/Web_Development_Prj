import http from 'node:http';
import {readFileSync} from 'node:fs';
import path from 'node:path';
import {fileURLToPath} from 'node:url';
import {createHash,timingSafeEqual} from 'node:crypto';
const base=path.dirname(fileURLToPath(import.meta.url));
for(const line of readFileSync(path.join(base,'..','.env.php-local'),'utf8').split(/\r?\n/)){
  if(!line.trim()||line.trim().startsWith('#'))continue;
  const at=line.indexOf('=');if(at<0)continue;
  const key=line.slice(0,at).trim();process.env[key]??=line.slice(at+1).trim().replace(/^['"]|['"]$/g,'');
}
export const VERSION='Xenova/paraphrase-multilingual-MiniLM-L12-v2@2c4055b12046f11709e9df2c122e59ffbdc2f900:q8';
let extractor,tail=Promise.resolve();
const cache=new Map();
const load=()=>extractor??=(async()=>{
 const {env,pipeline}=await import('@huggingface/transformers');
 env.cacheDir=path.join(base,'.cache','models');
 env.allowRemoteModels=process.env.AI_MODEL_OFFLINE!=='true';
 return pipeline('feature-extraction','Xenova/paraphrase-multilingual-MiniLM-L12-v2',{
  revision:'2c4055b12046f11709e9df2c122e59ffbdc2f900',dtype:'q8',device:'cpu',session_options:{intraOpNumThreads:2}
 });
})().catch(e=>{extractor=undefined;throw e});
export function normalize(text){
 return text.normalize('NFC').replace(/\b[^\s@]+@[^\s@]+\.[^\s@]+\b/g,'[email]').replace(/(?:\+?\d[\s.-]?){9,15}/g,'[phone]').replace(/\s+/g,' ').trim().slice(0,3200);
}
async function embed(text){
 text=normalize(text);
 const key=createHash('sha256').update(VERSION+text).digest('hex');
 if(cache.has(key))return cache.get(key);
 const task=tail.then(async()=>{
  if(cache.has(key))return cache.get(key);
  const pipeline=await load();
  const output=await pipeline(text,{pooling:'mean',normalize:true});
  const v=output.tolist()[0];
  if(v.length!==384||!v.every(Number.isFinite))throw Error('Invalid vector');
  if(cache.size>=2500)cache.delete(cache.keys().next().value);
  cache.set(key,v);return v;
 });
 tail=task.catch(()=>{});
 return task;
}
const send=(r,status,data)=>{if(!r.destroyed&&!r.writableEnded){r.writeHead(status,{'Content-Type':'application/json','Cache-Control':'no-store'});r.end(JSON.stringify(data));}};
export function createServer(encoder=embed,token=process.env.AI_LOCAL_TOKEN) {
let studentJobs=0,adminJobs=0;
const quotas=new Map(),inFlight=new Set();
const server=http.createServer(async(req,res)=>{
 const incoming=Buffer.from(req.headers.authorization||''),expected=Buffer.from('Bearer '+token);
 if(!token||incoming.length!==expected.length||!timingSafeEqual(incoming,expected))return send(res,403,{error:'Forbidden'});
 if(req.url==='/health'&&req.method==='GET')return send(res,200,{model:VERSION,loaded:!!extractor});
 if(req.url!=='/embed'||req.method!=='POST')return send(res,404,{error:'Not found'});
 let raw='';try{
  for await(const chunk of req){raw+=chunk;if(Buffer.byteLength(raw)>800000)throw Error('Payload too large')}
  const data=JSON.parse(raw);
  if(!Array.isArray(data.texts)||data.texts.length>201||!data.texts.length||data.texts.some(t=>typeof t!=='string'||t.length>4000))return send(res,400,{error:'Invalid texts'});
  const admin=data.kind==='admin',key=String(data.user_id);
  if(!Number.isSafeInteger(data.user_id)||data.user_id<1)return send(res,400,{error:'Invalid user'});
  const now=Date.now();for(const [k,q]of quotas)if(q.until<now)quotas.delete(k);
  const q=quotas.get(key)||{until:now+60000,count:0};
  if(admin?adminJobs>=1:(studentJobs>=2||q.count>=12||inFlight.has(key)||quotas.size>5000))return send(res,429,{error:'Busy'});
  if(admin)adminJobs++;else{studentJobs++;q.count++;quotas.set(key,q);inFlight.add(key)}
  const timer=setTimeout(()=>send(res,503,{error:'Unavailable'}),4500);
  try{
   const vectors=[];
   for(const text of data.texts)vectors.push(await encoder(text));
   send(res,200,{model:VERSION,vectors});
  }catch{send(res,503,{error:'Unavailable'})}
  finally{clearTimeout(timer);if(admin)adminJobs--;else{studentJobs--;inFlight.delete(key)}}
 }catch{send(res,400,{error:'Invalid request'})}
});
server.requestTimeout=10000;
return server;
}
if(process.argv.includes('--warmup')){
 const v=await embed('Máy chiếu trong phòng học không lên nguồn.');
 console.log('MiniLM ready: '+v.length+' dimensions');
 await(await extractor).dispose();
}else if(process.argv[1]===fileURLToPath(import.meta.url)){
 const token=process.env.AI_LOCAL_TOKEN;
 if(!token || token.length<32 || token.startsWith('replace_')){console.error('Set AI_LOCAL_TOKEN in .env.php-local before starting');process.exitCode=1}
 else createServer().listen(Number(process.env.AI_LOCAL_PORT||8091),'127.0.0.1',()=>console.log('UIT FIXED embeddings ready on loopback port '+(process.env.AI_LOCAL_PORT||8091)));
}

