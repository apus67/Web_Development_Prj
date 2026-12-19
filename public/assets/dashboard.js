'use strict';
let dashboardRequest = 0;
const scopeNames = {all:'Tất cả trạng thái',active:'Chờ duyệt & đã duyệt',approved:'Đã duyệt'};
function drillLink(d, extra={}) {return link('reports',{view:'all',from:d.filters.from,to:d.filters.to,scope:d.filters.scope,...extra});}
function chartRanks(items,d,key) {
  const max=Math.max(1,...items.map(x=>Number(x.count)));
  if(!items.length)return '<p class="muted">Không có báo cáo trong phạm vi đã chọn.</p>';
  return items.map(x=>`<a class="rank-row rank-link" href="${drillLink(d,{[key]:x.id??x.name})}" aria-label="Xem ${esc(labels[x.name]||x.name)}: ${x.count} báo cáo"><div class="rank-label"><span>${esc(labels[x.name]||x.name)}</span><strong>${x.count}</strong></div><div class="track"><div style="width:${Number(x.count)/max*100}%"></div></div></a>`).join('');
}
function trendChart(d) {
  const max=Math.max(1,...d.trend.map(t=>Number(t.total)));
  const ticks=[max,Math.floor(max/2),0].filter((v,i,a)=>a.indexOf(v)===i);
  return `<div class="trend-layout"><div class="y-axis">${ticks.map(v=>`<span>${v}</span>`).join('')}</div><div class="trend-scroll"><div class="trend-plot">${d.trend.map((t,index)=>`<button type="button" class="trend-column" data-trend="${index}" aria-label="${esc(t.day)}: ${t.total} báo cáo" title="${esc(t.day)}: ${t.total} báo cáo"><span class="trend-value">${t.total>0?t.total:''}</span><span class="trend-fill" style="height:${Number(t.total)/max*150}px"></span><span class="trend-date">${esc(t.day.slice(5))}</span></button>`).join('')}</div></div></div><div id="trend-selection" class="chart-selection" role="status">Chọn một cột để xem số liệu và danh sách báo cáo.</div>`;
}
function technicianRatings(rows=[]) {
  const content=rows.map(row=>{
    const count=Number(row.rating_count);
    const score=count?Number(row.average_rating).toLocaleString('vi-VN',{minimumFractionDigits:1,maximumFractionDigits:2}):null;
    return `<li><div><strong>${esc(row.full_name)}</strong><small>${esc(row.department_name||'Chưa có phòng ban')}</small></div>
      <div>${count?`<strong class="rating-inline">★ ${score}/5</strong><small>${count} lượt đánh giá</small>`:'<small>Chưa có đánh giá</small>'}</div></li>`;
  }).join('');
  return `<section class="panel chart-panel chart-wide"><h2>Điểm trung bình theo kỹ thuật viên</h2>
    <p class="muted">Chỉ tính báo cáo được tạo trong khoảng thời gian đã chọn và có sinh viên chấm sao. Điểm thuộc về người thực hiện lần sửa được xác nhận.</p>
    ${content?`<ul class="technician-ratings">${content}</ul>`:'<p>Chưa có kỹ thuật viên.</p>'}</section>`;
}
async function loadDashboard() {
  const requestId=++dashboardRequest;
  const params={days:$('#stats-days').value,scope:$('#stats-scope').value};
  const host=$('#dashboard');host.setAttribute('aria-busy','true');host.classList.add('is-loading');
  $('#dashboard-status').textContent='Đang cập nhật số liệu…';
  try {
    const d=await apiQuery('stats',params);if(requestId!==dashboardRequest)return;
    const n=(rows,status)=>Number(rows.find(x=>x.status===status)?.count||0),total=d.reports.reduce((s,x)=>s+Number(x.count),0);
    const cards=[['Tổng báo cáo',total,'Trong phạm vi đã chọn','<svg viewBox="0 0 24 24" aria-hidden="true" class="glyph"><path d="M5 3h14v18H5z M9 8h6M9 12h6M9 16h4"/></svg>',{}],['Chờ duyệt',n(d.reports,'PENDING'),'Chưa được quản trị viên duyệt','<svg viewBox="0 0 24 24" aria-hidden="true" class="glyph"><path d="M2 12a10 10 0 1 0 20 0 10 10 0 1 0-20 0M12 6v6l4 2"/></svg>',{status:'PENDING'}],['Đang xử lý',n(d.incidents,'ASSIGNED')+n(d.incidents,'IN_PROGRESS'),'Đã giao hoặc đang khắc phục','<svg viewBox="0 0 24 24" aria-hidden="true" class="glyph"><path d="M21 5a6 6 0 0 1-7 8l-8 8-3-3 8-8a6 6 0 0 1 8-7l-4 4 2 2z"/></svg>',{status:'OPEN_WORK'}],['Đã hoàn thành',n(d.incidents,'CLOSED'),'Sự cố đã đóng','<svg viewBox="0 0 24 24" aria-hidden="true" class="glyph"><path d="M4 12l5 5L20 6"/></svg>',{status:'CLOSED'}]];
    host.innerHTML=`<div class="stats-grid">${cards.map(([label,value,hint,icon,filter])=>`<a class="stat-card stat-link" href="${drillLink(d,filter)}"><div class="stat-label">${label}<span class="stat-icon">${icon}</span></div><b>${value}</b><small>${hint}</small></a>`).join('')}</div><p class="dashboard-summary">${esc(scopeNames[d.filters.scope])} · ${total} báo cáo · <a href="${drillLink(d,{status:'RESOLVED'})}">${n(d.incidents,'RESOLVED')} đã sửa, chưa đóng</a> · <a href="${drillLink(d,{status:'REVIEW_REQUIRED'})}">${Number(d.needs_review||0)} cần admin xem xét</a></p><div class="chart-grid"><section class="panel chart-panel"><h2>Xu hướng báo cáo</h2><p class="muted">Số báo cáo theo ${{day:'ngày',week:'tuần (từ thứ Hai)',month:'tháng'}[d.filters.bucket]}</p>${trendChart(d)}<details class="chart-data"><summary>Xem bảng số liệu</summary><div class="table-scroll"><table><thead><tr><th>Kỳ</th><th>Tổng</th><th>Chờ duyệt</th><th>Đã duyệt</th><th>Từ chối</th><th>Đã hủy</th><th>Đã gộp trùng</th></tr></thead><tbody>${d.trend.map(t=>`<tr><td><a href="${drillLink(d,{from:t.from,to:t.to})}">${esc(t.day)}</a></td><td>${t.total}</td><td>${t.pending}</td><td>${t.approved}</td><td>${t.rejected}</td><td>${t.cancelled}</td><td>${t.duplicate??0}</td></tr>`).join('')}</tbody></table></div></details></section><section class="panel chart-panel"><h2>Báo cáo theo tòa nhà</h2><p class="muted">Chọn tòa nhà để mở danh sách tương ứng.</p>${chartRanks(d.buildings,d,'building_id')}</section><section class="panel chart-panel"><h2>Danh mục sự cố</h2><p class="muted">Chọn danh mục để xem báo cáo.</p>${chartRanks(d.categories,d,'category_id')}</section><section class="panel chart-panel"><h2>Mức độ khẩn cấp</h2><p class="muted">Phân bố mức độ của các báo cáo trong phạm vi.</p>${chartRanks(d.urgencies,d,'urgency')}</section></div>${technicianRatings(d.technician_ratings)}<section class="panel chart-panel chart-wide"><h2>Khu vực ghi nhận nhiều báo cáo</h2><p class="muted">Tối đa 10 phòng; chọn một phòng để xem chi tiết.</p>${chartRanks(d.locations,d,'location_id')}</section>`;
    $$('[data-trend]',host).forEach(button=>button.onclick=()=>{
      $$('[data-trend]',host).forEach(b=>b.setAttribute('aria-pressed',String(b===button)));
      const t=d.trend[Number(button.dataset.trend)];$('#trend-selection').innerHTML=`<strong>${esc(t.day)}: ${t.total} báo cáo</strong><span>Chờ duyệt: ${t.pending} · Đã duyệt: ${t.approved} · Từ chối: ${t.rejected} · Đã hủy: ${t.cancelled} · Đã gộp trùng: ${t.duplicate??0}</span><a href="${drillLink(d,{from:t.from,to:t.to})}">Xem danh sách báo cáo trong kỳ</a>`;
    });
    $('#dashboard-status').textContent=`Đã cập nhật ${new Date().toLocaleTimeString('vi-VN')} · ${scopeNames[d.filters.scope]}`;
  } catch(error) {
    if(requestId!==dashboardRequest)return;
    host.innerHTML=empty('Không tải được thống kê',error.message);$('#dashboard-status').textContent='Chưa cập nhật được. Bấm “Làm mới” để thử lại.';
  } finally {if(requestId===dashboardRequest){host.removeAttribute('aria-busy');host.classList.remove('is-loading');}}
}
async function initDashboard() {
  // Bind before the initial network call, so an initial error never disables controls.
  ['#stats-days','#stats-scope'].forEach(s=>$(s).onchange=loadDashboard);
  $('#refresh-dashboard').onclick=loadDashboard;
  window.addEventListener('focus',loadDashboard);
  setInterval(()=>{if(!document.hidden)loadDashboard();},30000);
  await loadDashboard();
}
