'use strict';
const $ = (s, root=document) => root.querySelector(s);
const $$ = (s, root=document) => [...root.querySelectorAll(s)];
const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const link = (r, p={}) => './index.php?' + new URLSearchParams({r,...p});
const role = document.body.dataset.role;
const labels = {OPEN_WORK:'Đã giao / đang xử lý',PENDING:'Chờ duyệt',APPROVED:'Đã duyệt',REJECTED:'Từ chối',CANCELLED:'Đã hủy',PENDING_ASSIGNMENT:'Chờ phân công',ASSIGNED:'Đã phân công',IN_PROGRESS:'Đang xử lý',RESOLVED:'Đã hoàn tất',CRITICAL:'Khẩn cấp',HIGH:'Cao',MEDIUM:'Trung bình',LOW:'Thấp',UNSET:'Chưa xác định',CREATED:'Tạo mới',REASSIGNED:'Phân công lại',ACCEPTED:'Tiếp nhận'};
const color = v => ['RESOLVED','APPROVED','LOW'].includes(v)?'green':['CRITICAL','REJECTED','HIGH'].includes(v)?'red':['PENDING','PENDING_ASSIGNMENT','MEDIUM'].includes(v)?'orange':v==='CANCELLED'?'gray':'blue';
const badge = v => `<span class="badge ${color(v)}">${esc(labels[v] || v || 'Chưa xác định')}</span>`;
const date = v => v ? new Date(v.replace(' ','T')).toLocaleString('vi-VN',{hour:'2-digit',minute:'2-digit',day:'2-digit',month:'2-digit',year:'numeric'}) : '—';
const formData = form => Object.fromEntries(new FormData(form));
const empty = (title, subtitle='') => `<div class="empty"><span class="empty-symbol">▤</span><strong>${esc(title)}</strong>${esc(subtitle)}</div>`;
function toast(message) { const el=$('#toast');el.textContent=message;el.classList.add('visible');clearTimeout(toast.timer);toast.timer=setTimeout(()=>el.classList.remove('visible'),4500); }
async function api(path, data, method) {
  return request(link('api/'+path),data,method);
}
async function request(url, data, method) {
  const headers = {'X-CSRF-Token': $('meta[name="csrf-token"]').content};
  const multipart = data instanceof FormData;
  if (!multipart && data !== undefined) headers['Content-Type'] = 'application/json';
  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), 60000);
  try {
    const response = await fetch(url, {
      method: method || (data === undefined ? 'GET' : 'POST'), headers,
      body: multipart ? data : JSON.stringify(data), signal: controller.signal
    });
    const result = await response.json();
    if (!response.ok) throw new Error(result.error || 'Yêu cầu không thành công.');
    return result.data;
  } catch (error) {
    if (error instanceof TypeError || error instanceof SyntaxError || controller.signal.aborted)
      throw new Error('Không nhận được phản hồi từ máy chủ. Vui lòng thử lại.');
    throw error;
  } finally { clearTimeout(timer); }
}
function apiQuery(path,params={}) {return request(link('api/'+path,params));}
async function submit(form, fn) {
  const buttons=$$('button',form);buttons.forEach(b=>b.disabled=true);const err=$('.form-error',form);if(err)err.textContent='';
  try { await fn(); } catch(e) { if(err)err.textContent=e.message;else toast(e.message); } finally {buttons.forEach(b=>b.disabled=false);}
}
function options(items,valueKey='id',labelKey='name',selected='') {return items.map(x=>`<option value="${esc(x[valueKey])}" ${String(x[valueKey])===String(selected)?'selected':''}>${esc(x[labelKey])}</option>`).join('');}
function modal(title,body,onSubmit) {
  $('#modal-title').textContent=title;$('#modal-content').innerHTML=`<form id="modal-form"><div class="form-error" role="alert"></div>${body}</form>`;$('#modal').showModal();
  $('#modal-form').onsubmit=e=>{e.preventDefault();submit(e.currentTarget,()=>onSubmit(e.currentTarget));};
}
const actions = (label='Lưu thay đổi') => `<div class="form-actions"><button type="button" class="btn secondary" data-close>Hủy</button><button type="submit" class="btn primary">${label}</button></div>`;
document.addEventListener('click',e=>{if(e.target.closest('[data-close]'))$('#modal').close();});
$('#reveal')?.addEventListener('click', event => {
  const field = $('#password');
  const show = field.type === 'password';
  field.type = show ? 'text' : 'password';
  event.currentTarget.textContent = show ? 'Ẩn' : 'Hiện';
  event.currentTarget.setAttribute('aria-label', show ? 'Ẩn mật khẩu' : 'Hiện mật khẩu');
});
const menu = $('#mobile-menu');
if (menu) {
  const sidebar = $('.sidebar');
  function toggleMenu(open) {
    sidebar.classList.toggle('open', open);
    menu.setAttribute('aria-expanded', String(open));
    $('.workspace').inert = open;
    (open ? $('#close-menu') : menu).focus();
  }
  menu.onclick = () => toggleMenu(true);
  $('#close-menu').onclick = $('.scrim').onclick = () => toggleMenu(false);
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape' && sidebar.classList.contains('open')) toggleMenu(false);
  });
  matchMedia('(max-width: 800px)').addEventListener('change', () => toggleMenu(false));
  $('.nav-item.active')?.setAttribute('aria-current', 'page');
}
$$('[data-logout]').forEach(b=>b.onclick=async()=>{try{const r=await api('logout',{});location.href=r.redirect;}catch(e){toast(e.message);}});
const auth=$('[data-auth]');if(auth)auth.onsubmit=e=>{e.preventDefault();submit(auth,async()=>{const r=await api(auth.dataset.auth,formData(auth));location.href=r.redirect;});};
let master;const getMaster=async(refresh=false)=>!refresh&&master || (master=await api('master'));
const queryParams=new URLSearchParams(location.search);
let listPage=1,view=role==='ADMIN'?(queryParams.get('view')||'pending'):'all',listRequest=0;
const reportContext=Object.fromEntries(['from','to','scope','category_id','location_id','urgency'].filter(k=>queryParams.has(k)).map(k=>[k,queryParams.get(k)]));
function pager(data) { return `<div class="pagination"><span>${data.total} kết quả · Trang ${data.page}/${Math.max(1,data.totalPages)}</span><div><button data-page="${data.page-1}" ${data.page<=1?'disabled':''}>Trước</button> <button data-page="${data.page+1}" ${data.page>=data.totalPages?'disabled':''}>Sau</button></div></div>`; }
// Reuse the table headings as field labels in the narrow card layout.
function labelRows(container) {
  const table = $(container + ' table');
  if (!table) return;
  const headings = [...table.tHead.rows[0].cells].map(cell => cell.textContent);
  for (const row of table.tBodies[0].rows) {
    for (const cell of row.cells) cell.dataset.label = headings[cell.cellIndex];
  }
}
async function loadReports() {
  const request=++listRequest;
  try {
    const data=await apiQuery('reports',{...reportContext,page:listPage,view,building_id:$('#filter-building').value,floor_id:$('#filter-floor').value,status:$('#filter-status').value,search:$('#search').value});
    if(request!==listRequest)return;
    listPage=data.page;
    $('#report-list').innerHTML=data.items.length?`<div class="table-scroll"><table><thead><tr><th>Báo cáo / sự cố</th><th>Vị trí</th><th>Mức độ</th><th>Trạng thái</th><th>Ngày gửi</th><th></th></tr></thead><tbody>${data.items.map(r=>`<tr><td><strong>${esc(r.title)}</strong><small>#BC${String(r.id).padStart(4,'0')} · ${esc(r.category_name)}</small></td><td>${esc(r.location_name)}<small>${esc(r.building_name)} · ${esc(r.floor_name || 'Không phân tầng')}</small></td><td>${badge(r.incident_urgency || r.urgency)}</td><td>${badge(r.incident_status || r.status)}${r.assignee_name?`<small>${esc(r.assignee_name)}</small>`:''}</td><td><small>${date(r.created_at)}</small></td><td><a class="table-link" href="${link('detail',{id:r.id})}">Xem chi tiết</a></td></tr>`).join('')}</tbody></table></div>${pager(data)}`:empty('Chưa có báo cáo trong danh sách này','Báo cáo phù hợp với bộ lọc sẽ xuất hiện tại đây.');
    labelRows('#report-list');
    $$('[data-page]',$('#report-list')).forEach(b=>b.onclick=()=>{listPage=Number(b.dataset.page);loadReports();});
  } catch(e){$('#report-list').innerHTML=empty('Không tải được danh sách',e.message);}
}
async function initReports() {
  const m=await getMaster();$('#filter-building').innerHTML='<option value="">Tất cả tòa nhà</option>'+options(m.buildings);
  const statuses=role==='TECH_STAFF'?['ASSIGNED','IN_PROGRESS','RESOLVED']:['PENDING','APPROVED','REJECTED','CANCELLED','PENDING_ASSIGNMENT','ASSIGNED','IN_PROGRESS','RESOLVED','OPEN_WORK'];
  $('#filter-status').innerHTML='<option value="">Tất cả trạng thái</option>'+statuses.map(v=>`<option value="${v}">${labels[v]}</option>`).join('');
  $('#filter-building').onchange=()=>{$('#filter-floor').innerHTML='<option value="">Tất cả tầng</option>'+options(m.floors.filter(f=>String(f.building_id)===$('#filter-building').value));listPage=1;loadReports();};
  ['#filter-floor','#filter-status'].forEach(s=>$(s).onchange=()=>{listPage=1;loadReports();});
  let timer;$('#search').oninput=()=>{clearTimeout(timer);timer=setTimeout(()=>{listPage=1;loadReports();},250);};
  $$('[data-view]').forEach(b=>{b.classList.toggle('selected',b.dataset.view===view);b.onclick=()=>{view=b.dataset.view;listPage=1;$('#filter-status').value='';$$('[data-view]').forEach(x=>x.classList.toggle('selected',x===b));loadReports();};});
  $('#filter-building').value=queryParams.get('building_id')||'';
  $('#filter-floor').innerHTML='<option value="">Tất cả tầng</option>'+options(m.floors.filter(f=>String(f.building_id)===$('#filter-building').value));
  $('#filter-status').value=queryParams.get('status')||'';
  if(Object.keys(reportContext).length){const info=document.createElement('div');info.className='filter-context';info.innerHTML=`Đang xem dữ liệu từ biểu đồ: ${esc(scopeNames[reportContext.scope]||'Tất cả')} ${reportContext.from?`· Từ ${esc(reportContext.from)} đến trước ${esc(reportContext.to)}`:''}. <a href="${link('reports',{view:'all'})}">Bỏ bộ lọc biểu đồ</a>`;$('#report-list').before(info);}
  await loadReports();setInterval(()=>{if(!document.hidden)loadReports();},30000);
}
function setupUploader(input,container,max) {
  const state={ids:[],busy:false};
  input.onchange=async()=>{
    const files=[...input.files];if(files.length+state.ids.length>max){toast(`Tối đa ${max} ảnh.`);input.value='';return;}
    state.busy=true;input.disabled=true;
    for(const file of files){try{if(file.size>5*1024*1024)throw new Error('Ảnh không được quá 5 MB.');const fd=new FormData();fd.append('image',file);const r=await api('upload',fd);state.ids.push(r.id);const figure=document.createElement('figure');figure.innerHTML=`<span class="preview"><img src="${esc(r.url)}" alt="Ảnh đã tải lên"></span><button type="button">Bỏ ảnh</button>`;$('button',figure).onclick=()=>{state.ids=state.ids.filter(id=>id!==r.id);figure.remove();};container.append(figure);}catch(e){toast(e.message);}}
    state.busy=false;input.disabled=false;input.value='';
  };return state;
}
async function initNew() {
  const m=await getMaster();$('#building').innerHTML='<option value="">Chọn tòa nhà</option>'+options(m.buildings);$('#category').innerHTML='<option value="">Chọn danh mục</option>'+options(m.categories);
  function rooms(){const b=$('#building').value,f=$('#floor').value;$('#location').innerHTML='<option value="">Chọn phòng</option>'+options(m.locations.filter(l=>String(l.building_id)===b&&(f===''||String(l.floor_id)===f)));}
  $('#building').onchange=()=>{$('#floor').innerHTML='<option value="">Tất cả tầng</option>'+options(m.floors.filter(f=>String(f.building_id)===$('#building').value));rooms();};$('#floor').onchange=rooms;$('#building').onchange();
  const upload=setupUploader($('#report-images'),$('#report-previews'),3),form=$('#report-form');
  form.onsubmit=e=>{e.preventDefault();submit(form,async()=>{if(upload.busy)throw new Error('Vui lòng đợi tải ảnh hoàn tất.');const r=await api('reports',{...formData(form),media_ids:upload.ids});location.href=link('detail',{id:r.id});});};
}
function pictures(media=[]) {return `<div class="image-grid">${media.map(m=>`<a href="${esc(m.url)}" target="_blank" rel="noopener"><img src="${esc(m.url)}" alt="Ảnh minh chứng"></a>`).join('')}</div>`;}
let detail,detailRequest=0;
async function loadDetail() {
  const requestId=++detailRequest;const r=await api('reports/'+document.body.dataset.report);if(requestId!==detailRequest)return;detail=r;
  let controls='';
  if(role==='STUDENT'&&r.status==='PENDING')controls='<button class="btn danger" data-action="cancel">Hủy báo cáo</button>';
  if(role==='ADMIN'&&r.status==='PENDING')controls='<button class="btn primary" data-action="approve">Duyệt báo cáo</button><button class="btn danger" data-action="reject">Từ chối</button>';
  if(role==='ADMIN'&&r.incident_id&&r.incident_status!=='RESOLVED')controls+=`<button class="btn primary" data-action="assign">${r.assignee_id?'Phân công lại':'Phân công kỹ thuật viên'}</button>`;
  if(role==='TECH_STAFF'&&r.incident_status==='ASSIGNED')controls='<button class="btn primary" data-action="accept">Tiếp nhận công việc</button>';
  if(role==='TECH_STAFF'&&r.incident_status==='IN_PROGRESS')controls='<button class="btn secondary" data-action="progress">Ghi tiến độ</button><button class="btn primary" data-action="resolve">Hoàn tất xử lý</button>';
  $('#report-detail').innerHTML=`<div class="detail-grid"><div><article class="panel detail-panel"><div class="eyebrow">BÁO CÁO #BC${String(r.id).padStart(4,'0')}</div>${badge(r.incident_status||r.status)} <span>${badge(r.incident_urgency||r.urgency)}</span><h2>${esc(r.title)}</h2><p class="detail-description">${esc(r.description)}</p><dl class="detail-meta">${[['Vị trí',r.building_name+' · '+r.location_name],['Danh mục',r.category_name],['Người báo cáo',r.student_name],['Ngày gửi',date(r.created_at)],['Thời điểm phát hiện',date(r.observed_at)],['Phụ trách',r.assignee_name||'Chưa phân công'],['Phòng ban',r.department_name||'—'],['Hạn xử lý',date(r.deadline)]].map(([k,v])=>`<div><dt>${k}</dt><dd>${esc(v)}</dd></div>`).join('')}</dl>${pictures(r.media)}<div class="action-stack">${controls}</div></article><section class="panel detail-panel"><h2>Tiến độ xử lý</h2>${r.notes.length?r.notes.map(n=>`<div class="note-card"><p>${esc(n.content)}</p><small>${esc(n.author_name)} · ${date(n.created_at)}</small></div>`).join(''):'<p class="muted">Chưa có ghi chú tiến độ.</p>'}${r.resolution?`<div class="note-card"><h3>Kết quả khắc phục</h3><p>${esc(r.resolution.resolution_note)}</p><small>${date(r.resolution.resolved_at)}</small>${pictures(r.resolution.media)}</div>`:''}</section></div><aside><section class="panel detail-panel"><h2>Lịch sử hoạt động</h2><ul class="timeline">${r.histories.map(h=>`<li><strong>${esc(labels[h.action]||h.action)}</strong><small>${esc(h.actor_name)} · ${date(h.created_at)}</small>${h.reason?`<p>${esc(h.reason)}</p>`:''}</li>`).join('')}</ul></section></aside></div>`;
  $$('[data-action]').forEach(b=>b.onclick=()=>detailAction(b.dataset.action).catch(e=>toast(e.message)));
}
async function detailAction(action) {
  const r=detail,m=await getMaster(true);const finish=async(path,data)=>{await api(path,data);master=null;$('#modal').close();toast('Đã cập nhật thành công.');await loadDetail();};
  if(action==='accept'){await api('incidents/'+r.incident_id+'/accept',{});toast('Đã tiếp nhận công việc.');return loadDetail();}
  if(['cancel','reject','progress'].includes(action)){
    const field=action==='progress'?'content':'reason';modal({cancel:'Hủy báo cáo',reject:'Từ chối báo cáo',progress:'Ghi chú tiến độ'}[action],`<label>${action==='progress'?'Nội dung tiến độ':'Lý do'}<textarea name="${field}" required minlength="${action==='cancel'?3:2}" maxlength="1000" rows="4"></textarea></label>${actions('Xác nhận')}`,f=>finish(action==='progress'?`incidents/${r.incident_id}/progress`:`reports/${r.id}/${action==='reject'?'review':'cancel'}`,{...formData(f),...(action==='reject'?{action:'REJECT'}:{})}));return;
  }
  if(action==='approve') {modal('Duyệt báo cáo',`<label>Danh mục<select name="category_id">${options(m.categories,'id','name',r.category_id)}</select></label><label>Mức độ xác nhận<select name="urgency" required><option value="">Chọn mức độ</option>${['CRITICAL','HIGH','MEDIUM','LOW'].map(v=>`<option value="${v}" ${v===r.urgency?'selected':''}>${labels[v]}</option>`).join('')}</select></label><label>Ghi chú<textarea name="reason" maxlength="1000"></textarea></label>${actions('Duyệt & tạo sự cố')}`,f=>finish(`reports/${r.id}/review`,{...formData(f),action:'APPROVE'}));return;}
  if(action==='assign') {
    modal('Phân công kỹ thuật viên',`<label>Phòng ban<select name="department_id" id="assign-department" required><option value="">Chọn phòng ban</option>${options(m.departments,'id','name',r.department_id)}</select></label><label>Kỹ thuật viên<select name="assignee_id" id="assign-staff" required></select></label><p class="hint">Số công việc đang mở giúp cân đối khối lượng. Không giới hạn cứng số việc.</p><label>Hạn xử lý<input type="datetime-local" name="deadline" value="${esc(r.deadline?.replace(' ','T').slice(0,16)||'')}"></label><label>Ghi chú<textarea name="reason" maxlength="500"></textarea></label>${actions('Phân công')}`,f=>finish(`incidents/${r.incident_id}/assign`,formData(f)));
    const update=()=>{$('#assign-staff').innerHTML='<option value="">Chọn kỹ thuật viên</option>'+m.staff.filter(s=>String(s.department_id)===$('#assign-department').value).map(s=>`<option value="${s.id}">${esc(s.full_name)} · ${s.workload} việc đang mở</option>`).join('');};$('#assign-department').onchange=update;update();return;
  }
  if(action==='resolve') {
    let upload;modal('Hoàn tất xử lý',`<label>Kết quả khắc phục<textarea name="resolution_note" required minlength="5" maxlength="2000" rows="4"></textarea></label><label>Ảnh kết quả (tối đa 5 ảnh)<input id="resolve-images" type="file" multiple accept="image/jpeg,image/png,image/webp"></label><div id="resolve-previews" class="image-grid"></div>${actions('Xác nhận hoàn tất')}`,async f=>{if(upload.busy)throw new Error('Vui lòng đợi tải ảnh.');await finish(`incidents/${r.incident_id}/resolve`,{...formData(f),media_ids:upload.ids});});upload=setupUploader($('#resolve-images'),$('#resolve-previews'),5);
  }
}
let records=[],managePage=1;
const kind=document.body.dataset.kind;
function renderManage() {
  const q=$('#manage-search').value.toLowerCase(),active=$('#manage-active').value;
  const filtered=records.filter(r=>(r.full_name||r.name||'').toLowerCase().includes(q)||(r.email||'').toLowerCase().includes(q)).filter(r=>active===''||String(r.is_active)===active);
  managePage=Math.min(managePage,Math.max(1,Math.ceil(filtered.length/10)));
  const rows=filtered.slice((managePage-1)*10,managePage*10),people=['students','staff'].includes(kind);
  $('#manage-list').innerHTML=rows.length?`<div class="table-scroll"><table><thead><tr><th>${people?'Họ và tên':'Tên'}</th><th>${people?'Email / Phòng ban':'Mô tả'}</th><th>Trạng thái</th><th>Thao tác</th></tr></thead><tbody>${rows.map(r=>`<tr><td><strong>${esc(r.full_name||r.name)}</strong>${kind==='departments'?`<small>${r.member_count} thành viên · ${r.ongoing_count} việc đang mở</small>`:''}</td><td>${esc(r.email||r.description||'—')}${r.department_name?`<small>${esc(r.department_name)}</small>`:''}</td><td><span class="badge ${Number(r.is_active)?'green':'gray'}">${Number(r.is_active)?'Đang hoạt động':'Ngừng hoạt động'}</span></td><td><button class="table-link" data-edit="${r.id}">Chỉnh sửa</button> ${!Number(r.is_active)?`<button class="table-link" data-delete="${r.id}">Xóa</button>`:''}</td></tr>`).join('')}</tbody></table></div>${pager({total:filtered.length,page:managePage,totalPages:Math.ceil(filtered.length/10)})}`:empty('Chưa có dữ liệu','Thêm mới hoặc thay đổi bộ lọc để xem danh sách.');
  labelRows('#manage-list');
  $$('[data-edit]').forEach(b=>b.onclick=()=>editRecord(records.find(r=>Number(r.id)===Number(b.dataset.edit))).catch(e=>toast(e.message)));
  $$('[data-delete]').forEach(b=>b.onclick=()=>{modal('Xóa dữ liệu',`<p>Chỉ xóa được mục đã ngừng hoạt động và chưa có lịch sử liên quan.</p>${actions('Xác nhận xóa')}`,async()=>{await api(`manage/${kind}/${b.dataset.delete}`,{action:'delete'});$('#modal').close();await loadManage();});});
  $$('[data-page]',$('#manage-list')).forEach(b=>b.onclick=()=>{managePage=Number(b.dataset.page);renderManage();});
}
async function loadManage(){records=await api('manage/'+kind);if((managePage-1)*10>=records.length)managePage=1;master=null;renderManage();}
async function editRecord(record={}) {
  const source=await getMaster(true),m={...source,departments:[...source.departments]},people=['students','staff'].includes(kind);
  if(kind==='staff'&&record.department_id&&!m.departments.some(d=>Number(d.id)===Number(record.department_id))) m.departments.push({id:record.department_id,name:(record.department_name||'Phòng ban hiện tại')+' (ngừng hoạt động)'});
  modal(record.id?'Chỉnh sửa thông tin':'Thêm mới',`${people?`<label>Họ và tên<input name="full_name" value="${esc(record.full_name)}" minlength="2" maxlength="100" required></label><label>Email UIT<input type="email" name="email" value="${esc(record.email)}" required></label><label>Mật khẩu ${record.id?'(để trống để giữ nguyên)':''}<input type="password" name="password" minlength="8" ${record.id?'':'required'} autocomplete="new-password"></label>${kind==='staff'?`<label>Phòng ban<select name="department_id" required><option value="">Chọn phòng ban</option>${options(m.departments,'id','name',record.department_id)}</select></label>`:''}`:`<label>Tên<input name="name" value="${esc(record.name)}" minlength="2" maxlength="160" required></label><label>Mô tả<textarea name="description" maxlength="2000">${esc(record.description)}</textarea></label>`}<label><input type="checkbox" name="is_active" value="1" ${record.is_active===undefined||Number(record.is_active)?'checked':''}> Đang hoạt động</label>${kind==='departments'&&record.id?`<p class="hint">${record.active_staff_count} nhân sự đang hoạt động · ${record.assignment_count} lượt phân công · ${record.building_count} tòa nhà mặc định.</p>`:''}${actions()}`,async f=>{await api(`manage/${kind}${record.id?'/'+record.id:''}`,{...formData(f),is_active:$('[name=is_active]',f).checked?1:0});$('#modal').close();toast('Đã lưu thông tin.');await loadManage();});
  if (kind==='departments'&&record.id) {
    const department=await api(`manage/departments/${record.id}`);
    const members=document.createElement('section');members.innerHTML='<h3>Thành viên phòng ban</h3>'+ (department.members.length?department.members.map(u=>`<div class="note-card"><strong>${esc(u.full_name)}</strong><small>${esc(u.email)} · ${Number(u.is_active)?'Đang hoạt động':'Đã khóa'}</small></div>`).join(''):'<p class="muted">Chưa có thành viên.</p>');
    $('#modal-form').insertBefore(members,$('.form-actions',$('#modal-form')));
  }
}
async function loadMedia(){const rows=await api('media');$('#media-list').innerHTML=rows.length?rows.map(r=>`<figure><a href="${esc(r.url)}" target="_blank" rel="noopener"><img src="${esc(r.url)}" alt="Ảnh tạm"></a><button data-remove-media="${r.id}">Xóa ảnh</button></figure>`).join(''):empty('Chưa có ảnh tạm');$$('[data-remove-media]').forEach(b=>b.onclick=async()=>{try{await api(`media/${b.dataset.removeMedia}/delete`,{});await loadMedia();}catch(e){toast(e.message);}});}
async function init(){switch(document.body.dataset.page){case'reports':await initReports();break;case'new':await initNew();break;case'detail':await loadDetail(); { const refresh=()=>{if(!document.hidden&&!$('#modal').open)loadDetail().catch(e=>toast(e.message));}; window.addEventListener('focus',refresh); setInterval(refresh,15000); } break;case'dashboard':await initDashboard();break;case'manage':await loadManage();$('#create-record').onclick=()=>editRecord().catch(e=>toast(e.message));$('#manage-search').oninput=$('#manage-active').onchange=()=>{managePage=1;renderManage();};break;case'media':await loadMedia();$('#library-upload').onchange=async e=>{if(!e.target.files[0])return;const fd=new FormData();fd.append('image',e.target.files[0]);e.target.disabled=true;try{await api('upload',fd);await loadMedia();}catch(err){toast(err.message);}finally{e.target.disabled=false;e.target.value='';}};}}
init().catch(e=>toast(e.message));
