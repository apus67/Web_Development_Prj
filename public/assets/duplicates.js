'use strict';
// Loaded before app.js; helpers are resolved only when a feature is initialized.
window.UitDuplicates = {
  attach(form) {
    const host = $('#duplicate-notice');
    let sequence=0,timer,chosen=null,chosenSignature='',snapshot='',confirming=false;
    const draft=()=>Object.fromEntries(['location_id','category_id','title','description','observed_day','observed_period'].map(k=>[k,form.elements[k]?.value||'']));
    const signature=()=>JSON.stringify(draft());
    const hints={POSSIBLE_DUPLICATE:'Có thể cùng sự cố',PAST_EVENT:'Có thể gặp trước lần sửa chữa',POSSIBLE_RECURRENCE:'Có thể tái phát sau sửa chữa',NEEDS_TIME:'Cần xác định trước hay sau sửa chữa'};
    const current=(s)=>s===signature();
    function independent(){chosen=null;chosenSignature='';host.innerHTML='<p class="hint">Bạn có thể tiếp tục gửi báo cáo riêng nếu khác sự cố hoặc chưa chắc chắn.</p>';}
    function recurrence(c,s,relative){
      if(!current(s))return;
      chosen={recurrence_of_incident_id:c.incident_id,...(relative?{relative_to_repair:relative}:{})};chosenSignature=s;
      host.innerHTML='<div class="duplicate-card"><strong>Báo cáo mới sẽ tham chiếu lần sửa chữa của '+esc(c.reference)+'.</strong><p>Thông tin sửa chữa cũ vẫn được giữ. Báo cáo mới cần được quản trị viên duyệt.</p><button class="btn secondary" type="button" data-unlink>Gửi riêng không liên kết</button></div>';
      $('[data-unlink]',host).onclick=independent;
    }
    async function confirm(c,s,relative) {
      if(!current(s))return;
      const data={...draft(),expected_version:c.expected_version,...(relative?{relative_to_repair:relative}:{})};
      if(confirming)return;
      confirming=true;
      const controls=$$('button,input,select,textarea',form).map(el=>[el,el.disabled]);
      controls.forEach(([el])=>el.disabled=true);
      try{
        await api('reports/'+c.report_id+'/confirm',data);
        // The confirmation has been persisted. A later draft edit must not trigger a new post.
        location.href=link('confirmations');
      }catch(e){
        if(current(s)){const msg=document.createElement('p');msg.setAttribute('role','alert');msg.textContent=e.message;host.prepend(msg)}
      }finally{confirming=false;controls.forEach(([el,disabled])=>el.disabled=disabled)}
    }
    async function check() {
      const s=signature(),d=draft(),request=++sequence;snapshot=s;
      if(!d.location_id||!d.category_id||d.title.trim().length<5||d.description.trim().length<10){host.innerHTML='';return}
      host.innerHTML='<p class="hint">Đang kiểm tra báo cáo tương tự… Bạn vẫn có thể gửi báo cáo.</p>';
      try{
        const result=await api('duplicates/check',d);
        if(request!==sequence||!current(s))return;
        if(result.availability==='unavailable'){host.innerHTML='<p class="hint">Chưa kiểm tra được báo cáo tương tự. Bạn vẫn có thể gửi bình thường.</p>';return}
        if(!result.candidates.length){host.innerHTML='<p class="hint">Chưa tìm thấy báo cáo tương tự trong phạm vi đã kiểm tra.</p>';return}
        host.innerHTML='<div class="duplicate-heading"><h3>Có báo cáo có thể giống sự cố bạn gặp</h3><p>Đối chiếu vị trí và triệu chứng. Gợi ý có thể sai, bạn quyết định xác nhận hoặc gửi báo cáo riêng.</p></div>'+
          (result.availability==='partial'?'<p class="hint">Chỉ kiểm tra tối đa 100 báo cáo phù hợp gần nhất, có thể còn báo cáo chưa được xét.</p>':'')+
          result.candidates.map((c,i)=>'<article class="duplicate-card"><strong>'+esc(c.reference)+' — '+esc(c.summary)+'</strong><p>'+esc(c.symptom)+'</p><p>'+badge(c.status)+' · '+esc(hints[c.kind])+'</p><p class="hint">'+c.confirmation_count+' sinh viên xác nhận cùng gặp'+(c.resolved_at?' · Sửa lúc '+date(c.resolved_at):'')+'</p>'+
          (c.is_own_report?'<p class="hint">Đây là báo cáo của bạn.</p>':'')+
          (c.can_confirm?'<button type="button" class="btn primary" data-confirm="'+i+'">Tôi cũng gặp sự cố này</button>':'')+
          (c.kind==='NEEDS_TIME'?'<p>Bạn gặp lỗi trước hay sau lần sửa chữa này?</p><div class="action-stack">'+(!c.is_own_report?'<button type="button" class="btn secondary" data-before="'+i+'">Gặp trước khi sửa</button>':'')+'<button type="button" class="btn secondary" data-after="'+i+'">Hỏng lại sau khi sửa</button></div>':'')+
          (c.kind==='POSSIBLE_RECURRENCE'?'<button type="button" class="btn secondary" data-recur="'+i+'">Tạo báo cáo tái phát</button>':'')+'</article>').join('')+
          '<button type="button" class="btn secondary" data-independent>Khác sự cố / chưa chắc, tiếp tục gửi riêng</button>';
        $$('[data-confirm]',host).forEach(b=>b.onclick=()=>confirm(result.candidates[b.dataset.confirm],s));
        $$('[data-before]',host).forEach(b=>b.onclick=()=>confirm(result.candidates[b.dataset.before],s,'BEFORE'));
        $$('[data-after]',host).forEach(b=>b.onclick=()=>recurrence(result.candidates[b.dataset.after],s,'AFTER'));
        $$('[data-recur]',host).forEach(b=>b.onclick=()=>recurrence(result.candidates[b.dataset.recur],s));
        $('[data-independent]',host).onclick=independent;
      }catch(e){if(request===sequence&&current(s))host.innerHTML='<p class="hint">Chưa kiểm tra được. Bạn vẫn có thể gửi báo cáo.</p>'}
    }
    function changed(){
      const s=signature();if(s===snapshot)return;
      snapshot=s;chosen=null;chosenSignature='';sequence++;clearTimeout(timer);host.innerHTML='';
      timer=setTimeout(check,1000);
    }
    form.addEventListener('input',changed);form.addEventListener('change',changed);
    return {submission(){if(confirming)throw new Error('Vui lòng đợi xác nhận cùng gặp hoàn tất.');return chosen&&chosenSignature===signature()?chosen:{};}};
  },
  async mine(page=1){
    const host=$('#confirmation-list');
    try{
      const data=await apiQuery('confirmations',{page});
      host.innerHTML=data.items.length?data.items.map(f=>{
        const r=f.report,ended=['REJECTED','CANCELLED'].includes(r.report_status);
        return '<article class="panel detail-panel"><strong>'+esc(r.reference)+' — '+esc(r.summary)+'</strong><p>'+esc(r.symptom)+'</p><p>'+badge(r.status)+'</p><p class="hint">Bạn xác nhận lúc '+date(f.confirmed_at)+' · '+r.confirmation_count+' sinh viên cùng gặp</p>'+(r.resolved_at?'<p>Đã khắc phục lúc '+date(r.resolved_at)+'.</p>':'')+(ended?'<p>Báo cáo gốc đã '+(r.report_status==='REJECTED'?'bị từ chối':'được hủy')+'. Xác nhận của bạn vẫn được lưu.</p><a class="btn secondary" href="'+link('new')+'">Tạo báo cáo riêng</a>':'')+'</article>';
      }).join('')+pager(data):empty('Bạn chưa xác nhận cùng gặp sự cố nào');
      $$('[data-page]',host).forEach(b=>b.onclick=()=>this.mine(Number(b.dataset.page)));
    }catch(e){host.innerHTML=empty('Không tải được xác nhận',e.message)}
  },
  async groups(){
    const host=$('#report-list'),request=++listRequest;
    $('#search').disabled=true;$('#filter-status').disabled=true;
    if(!$('.duplicate-group',host))host.innerHTML='<div class="loading">Đang gom báo cáo tương tự…</div>';
    host.setAttribute('aria-busy','true');
    const ordinary='<button type="button" class="btn secondary" data-ordinary>Danh sách thường</button>';
    try{
      const data=await apiQuery('duplicates/groups',{page:listPage,building_id:$('#filter-building').value,floor_id:$('#filter-floor').value});
      if(request!==listRequest||view!=='groups')return;
      listPage=data.page;
      // Preserve expanded groups and comparison choices during automatic refresh.
      const expanded=new Set($$('.duplicate-group[open]',host).map(el=>el.dataset.groupKey));
      const selections=new Map($$('.duplicate-group',host).map(el=>[el.dataset.groupKey,$('select',el)?.value]));
      const focused=document.activeElement?.closest('.duplicate-group');
      const focusKey=focused?.dataset.groupKey;
      const focusSelect=document.activeElement?.tagName==='SELECT';
      host.innerHTML=(data.availability==='unavailable'?'<div class="empty"><strong>Chưa gom được báo cáo tương tự.</strong><p>AI đang bận hoặc chưa sẵn sàng. Dùng danh sách thường để tiếp tục duyệt.</p>'+ordinary+'</div>':
        '<div class="filter-context">AI gợi ý nhóm có thể trùng. Bạn có thể duyệt một đại diện để xử lý chung cả nhóm hoặc duyệt riêng từng báo cáo.'+(data.availability==='partial'?' Đang xét '+data.considered_reports+'/'+data.total_reports+' báo cáo.':'')+'</div>'+
        (data.items.length?data.items.map((g,gi)=>{
          const key=g.reports.map(r=>r.id).sort((a,b)=>a-b).join('-'),first=g.reports[0];
          return '<details class="duplicate-group" data-group-key="'+key+'"'+(expanded.has(key)?' open':'')+'><summary class="duplicate-summary"><span class="duplicate-warning-icon"><svg class="glyph" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3 2 21h20L12 3Zm0 6v5m0 3v.1"/></svg></span><span class="duplicate-summary-copy"><span class="duplicate-summary-top"><span class="duplicate-suspect">Có thể trùng lặp</span><span class="duplicate-count">'+g.reports.length+' báo cáo</span></span><span class="duplicate-summary-location">'+esc(first.building_name)+' · '+esc(first.location_name)+' · '+esc(first.category_name)+'</span><strong class="duplicate-summary-title">'+esc(first.title)+'</strong><span class="duplicate-expand-label"><span class="when-closed">Mở nhóm để xem và đối chiếu từng báo cáo</span><span class="when-open">Thu gọn danh sách đối chiếu</span></span></span><span class="duplicate-chevron"><svg class="glyph" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 5 7 7-7 7"/></svg></span></summary><div class="duplicate-group-body"><label>Báo cáo đối chiếu / đại diện<select data-comparison="'+gi+'">'+g.reports.map(r=>'<option value="'+r.id+'"'+(selections.get(key)===String(r.id)?' selected':'')+'>BC'+String(r.id).padStart(4,'0')+' — '+esc(r.student_name)+'</option>').join('')+'</select></label><div class="group-approval-action"><div><strong>Xử lý chung một sự cố</strong><p>Duyệt báo cáo đại diện đã chọn. Các báo cáo còn lại rời hàng chờ và cùng theo dõi tiến độ, không bị xóa.</p></div><button type="button" class="btn primary" data-approve-group="'+gi+'">Duyệt đại diện & gộp nhóm</button></div>'+
          g.reports.map((r,ri)=>'<article class="duplicate-card"><strong>BC'+String(r.id).padStart(4,'0')+' — '+esc(r.title)+'</strong><p>'+esc(r.student_name)+' · '+esc(r.location_name)+' · '+esc(r.category_name)+'</p><p class="detail-description">'+esc(r.description)+'</p><p class="hint">Phát hiện '+window.UitDuplicates.period(r.observed_at)+' · '+Number(r.confirmation_count||0)+' xác nhận</p>'+pictures(r.media)+'<div class="action-stack"><a class="btn primary" href="'+link('detail',{id:r.id})+'">Xem & duyệt riêng</a><button type="button" class="btn secondary" data-reject-group="'+gi+','+ri+'">Từ chối do trùng</button></div></article>').join('')+'</div></details>';}).join('')+pager(data):empty('Chưa có nhóm báo cáo tương tự','Các báo cáo đơn vẫn nằm trong Danh sách thường.'))+'<div class="filters">'+ordinary+'</div>');
      if(focusKey){
        const group=$$('.duplicate-group',host).find(el=>el.dataset.groupKey===focusKey);
        (group&&(focusSelect?$('select',group):$('summary',group)))?.focus({preventScroll:true});
      }
      $$('[data-ordinary]',host).forEach(b=>b.onclick=()=>{view='pending';listPage=1;$$('[data-view]').forEach(t=>t.classList.toggle('selected',t.dataset.view===view));loadReports()});
      $$('[data-page]',host).forEach(b=>b.onclick=()=>{listPage=Number(b.dataset.page);this.groups()});
      $$('[data-approve-group]',host).forEach(b=>b.onclick=()=>{
        const gi=Number(b.dataset.approveGroup),g=data.items[gi];
        const selected=Number($('[data-comparison="'+gi+'"]',host).value);
        this.approveGroup(g,selected);
      });
      $$('[data-reject-group]',host).forEach(b=>b.onclick=async()=>{
        const [gi,ri]=b.dataset.rejectGroup.split(',').map(Number);
        const comparison=$('[data-comparison="'+gi+'"]',host).value;
        const r=data.items[gi].reports[ri];
        if(String(r.id)===comparison)return toast('Chọn báo cáo đối chiếu khác báo cáo cần từ chối.');
        detail=r;
        try{await detailAction('reject');$('textarea[name=reason]',$('#modal')).value='Báo cáo có thể trùng với BC'+String(comparison).padStart(4,'0')+'.';}catch(e){toast(e.message)}
      });
    }catch(e){if(request===listRequest&&view==='groups'){host.innerHTML=empty('Không tải được nhóm',e.message)+'<div class="filters">'+ordinary+'</div>';$('[data-ordinary]',host).onclick=()=>{view='pending';listPage=1;loadReports()}}}
    finally{if(request===listRequest)host.removeAttribute('aria-busy');}
  },
  approveGroup(group,representativeId){
    const representative=group.reports.find(r=>Number(r.id)===representativeId);
    if(!representative)return toast('Hãy chọn một báo cáo đại diện trong nhóm.');
    const code=id=>'BC'+String(id).padStart(4,'0');
    modal('Duyệt đại diện & gộp nhóm',
      '<div class="group-approval-confirm"><p><strong>'+esc(code(representativeId))+' — '+esc(representative.title)+'</strong> sẽ đại diện cho '+group.reports.length+' báo cáo.</p><p>Chỉ tạo một sự cố để phân công. '+(group.reports.length-1)+' báo cáo còn lại được đánh dấu Đã gộp trùng, rời hàng chờ và đồng bộ tiến độ xử lý. Nội dung, ảnh và lịch sử từng báo cáo được giữ.</p><p class="hint">Nhóm gồm '+group.reports.map(r=>esc(code(r.id))).join(', ')+'.</p></div>'+
      '<label>Mức độ khẩn cấp xác nhận<select name="urgency" required><option value="">Chọn mức độ</option>'+['CRITICAL','HIGH','MEDIUM','LOW'].map(v=>'<option value="'+v+'"'+(v===representative.urgency?' selected':'')+'>'+esc(labels[v])+'</option>').join('')+'</select></label>'+
      '<label>Ghi chú xử lý chung (không bắt buộc)<textarea name="reason" maxlength="1000" rows="3"></textarea></label>'+actions('Duyệt & gộp '+group.reports.length+' báo cáo'),
      async form=>{
        const result=await api('duplicates/approve-group',{...formData(form),representative_id:representativeId,group_token:group.group_token});
        $('#modal').close();master=null;
        toast('Đã duyệt '+code(result.representative_id)+' và liên kết '+result.grouped_report_ids.length+' báo cáo trùng.');
        await loadReports();
      });
  },
  period(value){
    if(!value)return 'Không rõ ngày/buổi';
    const d=value.slice(0,10).split('-').reverse().join('/');
    return esc(d+' · '+(Number(value.slice(11,13))<12?'Sáng':'Chiều'));
  }
};

