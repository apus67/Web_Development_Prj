const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');const vm=require('node:vm');
function harness(){
  const elements=Object.fromEntries(['#stats-days','#stats-scope','#dashboard','#dashboard-status','#refresh-dashboard'].map(id=>[id,{value:id==='#stats-days'?'30':'all',innerHTML:'',textContent:'',setAttribute(){},removeAttribute(){},classList:{add(){},remove(){}}}]));
  const pending=[];
  const context={console,Date,URLSearchParams,setInterval(){},window:{addEventListener(){}},document:{hidden:false},$:s=>elements[s],$$:()=>[],esc:v=>String(v??''),labels:{},empty:(a,b)=>a+' '+b,link:(r,p)=>r+'?'+new URLSearchParams(p),apiQuery:()=>new Promise((resolve,reject)=>pending.push({resolve,reject}))};
  vm.createContext(context);vm.runInContext(fs.readFileSync(__dirname+'/../public/assets/dashboard.js','utf8'),context);
  return {context,elements,pending};
}
function data(scope,count){return {reports:[{status:'APPROVED',count}],incidents:[],trend:[{day:'2026-12-04',from:'2026-12-04',to:'2026-12-05',total:count,pending:0,approved:count,rejected:0,cancelled:0}],buildings:[],categories:[],urgencies:[],locations:[],filters:{scope,from:'2026-12-04',to:'2026-12-05',bucket:'day'}};}
test('a slow old response cannot overwrite the latest filter',async()=>{const h=harness();const old=h.context.loadDashboard();h.elements['#stats-scope'].value='approved';const recent=h.context.loadDashboard();h.pending[1].resolve(data('approved',2));await recent;const rendered=h.elements['#dashboard'].innerHTML;h.pending[0].resolve(data('all',99));await old;assert.equal(h.elements['#dashboard'].innerHTML,rendered);assert.match(rendered,/>2<\/b>/);});
test('stale request failure cannot remove a newer successful chart',async()=>{const h=harness();const old=h.context.loadDashboard();const recent=h.context.loadDashboard();h.pending[1].resolve(data('all',3));await recent;const rendered=h.elements['#dashboard'].innerHTML;h.pending[0].reject(new Error('old failure'));await old;assert.equal(h.elements['#dashboard'].innerHTML,rendered);});
test('controls stay usable after initial network failure and retry recovers',async()=>{const h=harness();const initial=h.context.initDashboard();assert.equal(typeof h.elements['#stats-scope'].onchange,'function');h.pending[0].reject(new Error('offline'));await initial;assert.match(h.elements['#dashboard'].innerHTML,/offline/);const retry=h.elements['#refresh-dashboard'].onclick();h.pending[1].resolve(data('all',4));await retry;assert.match(h.elements['#dashboard'].innerHTML,/>4<\/b>/);});
test('zero has zero height and chart columns are keyboard accessible buttons',()=>{const h=harness();const html=h.context.trendChart(data('all',0));assert.match(html,/height:0px/);assert.match(html,/<button type="button"/);assert.match(html,/aria-label="2026-12-04: 0 báo cáo"/);});
