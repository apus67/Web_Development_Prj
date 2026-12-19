'use strict';
(() => {
  const bell=$('#bell'), box=$('#inbox'), list=$('#inbox-list'), badge=$('#bell-count');
  const status=$('#inbox-status'), all=$('#read-all'), more=$('#inbox-more'), pages=$('#inbox-pager');
  let page=1, expanded=false, latest=null, snapshot=0, requestId=0, busy=false, scanning=false, scanned='', retryAt=0;
  const relative=value=>{
    const minutes=Math.floor((Date.now()-Date.parse(value.replace(' ','T')+'+07:00'))/60000);
    if(minutes<1)return 'Vừa xong';
    if(minutes<60)return minutes+' phút trước';
    if(minutes<1440)return Math.floor(minutes/60)+' giờ trước';
    return date(value);
  };

  function destination(n) {
    if(n.target==='groups')return link('reports',{view:'groups'});
    if(n.target==='confirmations')return link('confirmations');
    if(n.target==='detail' && n.report_id)return link('detail',{id:n.report_id});
    return link('reports');
  }

  function render(data) {
    const count=Number(data.unread);
    page=data.page;
    snapshot=Number(data.latest);
    badge.textContent=count>99?'99+':String(count);
    badge.hidden=!count;
    bell.setAttribute('aria-label','Thông báo, '+count+' chưa đọc');
    all.disabled=!count;
    status.textContent=data.total?(count?count+' chưa đọc':'Đã đọc tất cả'):'Bạn chưa có thông báo nào.';
    const items=data.items.slice(0,expanded?10:5);
    const focused=document.activeElement?.dataset.notice;
    const scroll=list.scrollTop;
    list.innerHTML=items.map(n=>`<a href="${esc(destination(n))}" data-notice="${n.id}" class="notice-row ${n.read_at?'':'unread'}">
      <strong>${n.priority==='URGENT'?'<span class="notice-alert">Ưu tiên</span> ':''}${esc(n.title)}</strong>
      <span>${esc(n.message)}</span><small title="${esc(date(n.created_at))}">${n.read_at?'':'Chưa đọc · '}${esc(relative(n.created_at))}</small></a>`).join('');
    if(focused)list.querySelector('[data-notice="'+focused+'"]')?.focus({preventScroll:true});
    list.scrollTop=scroll;
    more.hidden=expanded||data.total<=5;
    pages.hidden=!expanded||data.pages<=1;
    $('#inbox-prev').disabled=page<=1;
    $('#inbox-next').disabled=page>=data.pages;
    $('span',pages).textContent=page+' / '+data.pages;
    const newest=items[0];
    if(latest!==null && snapshot>latest && count && box.hidden){
      toast(page===1 && newest && !newest.read_at?newest.title:'Bạn có thông báo mới.');
    }
    latest=snapshot;
  }

  // Scan only after changes to the pending queue. The bell does not wait for MiniLM.
  async function scan(version) {
    if(!version||scanned===version||scanning||Date.now()<retryAt)return;
    scanning=true;
    try {
      const data=await api('notifications/scan',{});
      if(data.availability!=='unavailable')scanned=version;
      else retryAt=Date.now()+60000;
    } catch { retryAt=Date.now()+60000; }
    finally { scanning=false; }
  }

  async function refresh(force=false) {
    if(document.hidden || (busy&&!force))return;
    const id=++requestId;
    busy=true;
    try {
      const data=await apiQuery('notifications',{page});
      if(id!==requestId)return;
      render(data);
      if(role==='ADMIN')scan(data.pending_version);
    } catch(e) {
      if(id===requestId)status.textContent='Chưa thể cập nhật. '+e.message;
    } finally { if(id===requestId)busy=false; }
  }

  function toggle(open) {
    box.hidden=!open;
    bell.setAttribute('aria-expanded',String(open));
    if(open){refresh(true);$('#close-inbox').focus({preventScroll:true});}
  }
  bell.onclick=()=>toggle(box.hidden);
  $('#close-inbox').onclick=()=>{toggle(false);bell.focus();};
  document.addEventListener('keydown',e=>{if(e.key==='Escape'&&!box.hidden)$('#close-inbox').click();});
  document.addEventListener('click',e=>{
    if(!box.hidden&&!box.contains(e.target)&&!bell.contains(e.target))toggle(false);
  });
  list.onclick=async e=>{
    const row=e.target.closest('[data-notice]');
    if(!row)return;
    e.preventDefault();
    try{
      await api('notifications/'+row.dataset.notice+'/read',{});
      location.assign(row.href);
    }catch(err){status.textContent=err.message;}
  };
  all.onclick=async()=>{
    all.disabled=true;
    try{await api('notifications/read-all',{through:snapshot});await refresh(true);}
    catch(e){status.textContent=e.message;all.disabled=false;}
  };
  function showPage(n){expanded=true;page=n;list.scrollTop=0;refresh(true);}
  more.onclick=()=>showPage(1);
  $('#inbox-prev').onclick=()=>showPage(page-1);
  $('#inbox-next').onclick=()=>showPage(page+1);
  document.addEventListener('visibilitychange',()=>refresh());
  refresh();
  setInterval(()=>refresh(),10000);
})();
