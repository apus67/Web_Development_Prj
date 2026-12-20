'use strict';
const $ = (s, root=document) => root.querySelector(s);
const $$ = (s, root=document) => [...root.querySelectorAll(s)];
const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const link = (r, p={}) => './index.php?' + new URLSearchParams({r,...p});
const role = document.body.dataset.role;
const labels = {DUPLICATE:'Đã gộp trùng',GROUPED_AS_DUPLICATE:'Gắn báo cáo trùng',OPEN_WORK:'Đã giao / đang xử lý',PENDING:'Chờ duyệt',APPROVED:'Đã duyệt',REJECTED:'Từ chối',CANCELLED:'Đã hủy',PENDING_ASSIGNMENT:'Chờ phân công',ASSIGNED:'Đã phân công',IN_PROGRESS:'Đang xử lý',RESOLVED:'Đã sửa',CLOSED:'Đã hoàn thành',REPAIR_CONFIRMED:'Sinh viên xác nhận hoàn thành',REOPENED:'Yêu cầu sửa lại',REVIEW_REQUIRED:'Cần admin xem xét',FORCE_CLOSED:'Admin đóng sự cố',AUTO_CLOSED:'Tự đóng do hết hạn',CRITICAL:'Khẩn cấp',HIGH:'Cao',MEDIUM:'Trung bình',LOW:'Thấp',UNSET:'Chưa xác định',CREATED:'Tạo mới',REASSIGNED:'Phân công lại',ACCEPTED:'Tiếp nhận'};
const color = v => {

    const statusColors = {

        // Trạng thái báo cáo
        PENDING: 'orange',
        APPROVED: 'blue',
        REJECTED: 'red',
        CANCELLED: 'gray',
        DUPLICATE: 'gray',

        // Trạng thái xử lý
        PENDING_ASSIGNMENT: 'orange',
        ASSIGNED: 'blue',
        IN_PROGRESS: 'purple',
        RESOLVED: 'teal',
        CLOSED: 'green',

        // Xử lý lại
        REOPENED: 'orange',
        REVIEW_REQUIRED: 'red',

        // Mức độ sự cố
        CRITICAL: 'critical',
        HIGH: 'high',
        MEDIUM: 'yellow',
        LOW: 'green',
        UNSET: 'gray'
    };

    return statusColors[v] || 'blue';
};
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
// ==========================================
// XỬ LÝ ĐĂNG NHẬP VÀ ĐĂNG KÝ
// ==========================================

const auth = $('[data-auth]');

if (auth) {

    auth.onsubmit = e => {

        e.preventDefault();

        // Chỉ kiểm tra xác nhận khi đăng ký

        if (auth.dataset.auth === 'register') {

            const valid = validateRegisterPassword();

            if (!valid) {

                auth.reportValidity();

                return;
            }
        }

        submit(auth, async () => {

            const result = await api(
                auth.dataset.auth,
                formData(auth)
            );

            location.href = result.redirect;

        });
    };
}
let master;const getMaster=async(refresh=false)=>!refresh&&master || (master=await api('master'));
const queryParams=new URLSearchParams(location.search);
let listPage=1,view=role==='ADMIN'?(queryParams.get('view')||'groups'):'all',listRequest=0;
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

// ==========================================
// 01. ĐỊNH DẠNG KHOẢNG THỜI GIAN
// ==========================================

function formatDeadlineDuration(milliseconds) {

    const totalMinutes = Math.floor(
        Math.abs(milliseconds) / 60000
    );

    const days = Math.floor(
        totalMinutes / 1440
    );

    const hours = Math.floor(
        (totalMinutes % 1440) / 60
    );

    const minutes = totalMinutes % 60;

    if (days > 0) {

        return hours > 0
            ? days + ' ngày ' + hours + ' giờ'
            : days + ' ngày';
    }

    if (hours > 0) {

        return minutes > 0
            ? hours + ' giờ ' + minutes + ' phút'
            : hours + ' giờ';
    }

    if (minutes > 0) {

        return minutes + ' phút';
    }

    return 'dưới 1 phút';
}

// ==========================================
// 02. XÁC ĐỊNH TRẠNG THÁI DEADLINE
// ==========================================

function getDeadlineInfo(report) {

    const status = report.incident_status;

    const deadline = report.deadline;

    // Công việc đã hoàn thành

    if (status === 'CLOSED') {

        return {
            type: 'completed',
            title: 'Đã hoàn thành',
            message: 'Công việc đã được đóng.',
            active: false
        };
    }

    // Kỹ thuật viên đã sửa xong

    if (status === 'RESOLVED') {

        return {
            type: 'resolved',
            title: 'Đã sửa',
            message: 'Đang chờ xác nhận kết quả.',
            active: false
        };
    }

    // Chỉ theo dõi deadline công việc đang mở

    if (!['ASSIGNED', 'IN_PROGRESS'].includes(status)) {

        return {
            type: 'none',
            title: 'Chưa áp dụng',
            message: 'Chưa có công việc cần xử lý.',
            active: false
        };
    }

    // Chưa có deadline

    if (!deadline) {

        return {
            type: 'none',
            title: 'Chưa có hạn xử lý',
            message: 'Chưa được thiết lập thời hạn.',
            active: false
        };
    }

    // Database sử dụng giờ Việt Nam UTC+7

    const deadlineDate = new Date(
        deadline.replace(' ', 'T') + '+07:00'
    );

    // Kiểm tra thời gian hợp lệ

    if (Number.isNaN(deadlineDate.getTime())) {

        return {
            type: 'none',
            title: 'Thời hạn không hợp lệ',
            message: 'Vui lòng kiểm tra thời hạn.',
            active: false
        };
    }

    const now = Date.now();

    const difference = deadlineDate.getTime() - now;

    const oneDay = 24 * 60 * 60 * 1000;

    const duration = formatDeadlineDuration(
        difference
    );

    // Quá hạn

    if (difference <= 0) {

        return {
            type: 'overdue',
            title: 'Quá hạn ' + duration,
            message:
                'Công việc đã quá hạn ' +
                duration +
                '. Vui lòng ưu tiên xử lý.',
            active: true
        };
    }

    // Sắp đến hạn

    if (difference <= oneDay) {

        return {
            type: 'soon',
            title: 'Còn ' + duration,
            message:
                'Chỉ còn ' +
                duration +
                ' để hoàn thành công việc.',
            active: true
        };
    }

    // Vẫn còn hạn

    return {
        type: 'normal',
        title: 'Còn ' + duration,
        message:
            'Thời gian xử lý còn lại ' +
            duration +
            '.',
        active: true
    };
}

// ==========================================
// 03. ICON DEADLINE
// ==========================================

function deadlineIcon(type) {

    let content = '';

    if (type === 'overdue' || type === 'soon') {

        content = `
            <path d="
                M10.3 3.8
                L2.8 17
                A2 2 0 0 0 4.5 20
                H19.5
                A2 2 0 0 0 21.2 17
                L13.7 3.8
                A2 2 0 0 0 10.3 3.8
                Z
            "/>

            <path d="M12 9v4"/>

            <path d="M12 16h.01"/>
        `;

    } else if (
        type === 'completed' ||
        type === 'resolved'
    ) {

        content = `
            <circle cx="12" cy="12" r="9"/>
            <path d="M8 12l3 3 5-6"/>
        `;

    } else {

        content = `
            <circle cx="12" cy="12" r="9"/>
            <path d="M12 7v5l3 2"/>
        `;
    }

    return `
        <svg
            class="deadline-svg"
            width="16"
            height="16"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.8"
            stroke-linecap="round"
            stroke-linejoin="round"
            aria-hidden="true">

            ${content}

        </svg>
    `;
}

// ==========================================
// 04. ĐỊNH DẠNG NGÀY GIỜ DEADLINE
// ==========================================

function formatDeadlineDate(value) {

    if (!value) return 'Chưa thiết lập';

    const d = new Date(
        value.replace(' ', 'T') + '+07:00'
    );

    if (Number.isNaN(d.getTime())) {

        return 'Không hợp lệ';
    }

    return d.toLocaleString('vi-VN', {

        timeZone: 'Asia/Ho_Chi_Minh',

        hour: '2-digit',
        minute: '2-digit',

        day: '2-digit',
        month: '2-digit',
        year: 'numeric',

        hour12: false
    });
}

// ==========================================
// 05. HIỂN THỊ DEADLINE TRONG DANH SÁCH
// ==========================================

function renderStaffDeadlines(items) {

    // Chỉ áp dụng cho kỹ thuật viên

    if (role !== 'TECH_STAFF') return;

    const table = document.querySelector(
        '#report-list table'
    );

    if (!table || !table.tBodies.length) return;

    const rows = table.tBodies[0].rows;

    // Đổi tên tiêu đề cột ngày gửi

    const heading = table.tHead?.rows[0]?.cells[4];

    if (heading) {

        heading.textContent = 'Ngày gửi / Hạn xử lý';
    }

    Array.from(rows).forEach((row, index) => {

        const report = items[index];

        if (!report || !row.cells[4]) return;

        const info = getDeadlineInfo(report);

        const cell = row.cells[4];

        cell.dataset.label = 'Ngày gửi / Hạn xử lý';

        // Xóa deadline cũ nếu đã có

        const oldDeadline = cell.querySelector(
            '.staff-deadline'
        );

        if (oldDeadline) {

            oldDeadline.remove();
        }

        // Cập nhật màu của dòng

        row.classList.toggle(
            'staff-row-overdue',
            info.type === 'overdue'
        );

        row.classList.toggle(
            'staff-row-soon',
            info.type === 'soon'
        );

        // Không lặp lại trạng thái đã hoàn thành

        if (
            info.type === 'completed' ||
            info.type === 'resolved'
        ) {

            return;
        }

        const deadlineText = report.deadline
            ? formatDeadlineDate(report.deadline)
            : '';

        const block = document.createElement('div');

        block.className =
            'staff-deadline deadline-' + info.type;

        block.innerHTML = `

            ${deadlineText ? `

                <span class="deadline-date">

                    Hạn: ${esc(deadlineText)}

                </span>

            ` : ''}

            <span class="deadline-badge">

                ${deadlineIcon(info.type)}

                ${esc(info.title)}

            </span>
        `;

        cell.appendChild(block);
    });
}

// ==========================================
// ICON THỐNG KÊ CÁ NHÂN
// ==========================================

function personalStatIcon(type) {

    const icons = {

        total: `
            <rect
                x="5" y="3"
                width="14" height="18"
                rx="2"
            />
            <path d="M9 8h6M9 12h6M9 16h4"/>
        `,

        pending: `
            <circle cx="12" cy="12" r="9"/>
            <path d="M12 7v5l3 2"/>
        `,

        assigned: `
            <rect
                x="3" y="5"
                width="18" height="16"
                rx="2"
            />
            <path d="M16 3v4M8 3v4M3 10h18"/>
            <path d="M8 15h8"/>
        `,

        progress: `
            <path d="
                M21 5a6 6 0 0 1-7 8
                l-8 8-3-3 8-8
                a6 6 0 0 1 8-7
                l-4 4 2 2z
            "/>
        `,

        resolved: `
            <path d="
                M21 11.5a8.5 8.5 0 0 1-8.5 8.5
                H5l-3 2 1-6
                a8.5 8.5 0 1 1 18-4.5
            "/>
            <path d="M8 12l3 3 5-6"/>
        `,

        closed: `
            <circle cx="12" cy="12" r="9"/>
            <path d="M8 12l3 3 5-6"/>
        `
    };

    return `
        <svg
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.8"
            stroke-linecap="round"
            stroke-linejoin="round"
            aria-hidden="true">

            ${icons[type] || icons.total}

        </svg>
    `;
}
// ==========================================
// THỐNG KÊ CÁ NHÂN THEO ROLE
// ==========================================

function renderPersonalStats(stats) {

    const container = $('#personal-stats');

    // Admin không có khu vực này
    if (!container) return;

    if (!stats) {

        container.innerHTML = `
            <div class="personal-loading">
                Chưa có dữ liệu thống kê.
            </div>
        `;

        container.setAttribute('aria-busy', 'false');

        return;
    }

    let cards = [];

    // ======================================
    // SINH VIÊN
    // ======================================

    if (role === 'STUDENT') {

        cards = [

            {
                title: 'Tổng báo cáo',
                value: stats.total,
                icon: 'total',
                theme: 'blue',
                filter: '',
                description: 'Báo cáo của bạn'
            },

            {
                title: 'Chờ duyệt',
                value: stats.pending,
                icon: 'pending',
                theme: 'orange',
                filter: 'PENDING',
                description: 'Chờ quản trị viên'
            },

            {
                title: 'Đang xử lý',
                value: stats.open_work,
                icon: 'progress',
                theme: 'purple',
                filter: 'OPEN_WORK',
                description: 'Đã giao hoặc đang sửa'
            },

            {
                title: 'Chờ xác nhận',
                value: stats.resolved,
                icon: 'resolved',
                theme: 'teal',
                filter: 'RESOLVED',
                description: 'Đã sửa, chưa đóng'
            },

            {
                title: 'Hoàn thành',
                value: stats.closed,
                icon: 'closed',
                theme: 'green',
                filter: 'CLOSED',
                description: 'Sự cố đã đóng'
            }
        ];
    }

    // ======================================
    // KỸ THUẬT VIÊN
    // ======================================

    if (role === 'TECH_STAFF') {

        cards = [

            {
                title: 'Tổng công việc',
                value: stats.total,
                icon: 'total',
                theme: 'blue',
                filter: '',
                description: 'Công việc của bạn'
            },

            {
                title: 'Chờ tiếp nhận',
                value: stats.assigned,
                icon: 'assigned',
                theme: 'orange',
                filter: 'ASSIGNED',
                description: 'Công việc mới được giao'
            },

            {
                title: 'Đang xử lý',
                value: stats.in_progress,
                icon: 'progress',
                theme: 'purple',
                filter: 'IN_PROGRESS',
                description: 'Đang tiến hành sửa chữa'
            },

            {
                title: 'Chờ xác nhận',
                value: stats.resolved,
                icon: 'resolved',
                theme: 'teal',
                filter: 'RESOLVED',
                description: 'Đã sửa, chưa đóng'
            },

            {
                title: 'Hoàn thành',
                value: stats.closed,
                icon: 'closed',
                theme: 'green',
                filter: 'CLOSED',
                description: 'Công việc đã đóng'
            }
        ];
    }

    const selectedStatus = $('#filter-status').value;

    // Tạo giao diện từng thẻ

    container.innerHTML = cards.map(card => `

        <button
            type="button"
            class="personal-card personal-${card.theme}"
            data-personal-status="${card.filter}"
            aria-pressed="${selectedStatus === card.filter}">

            <span class="personal-card-top">

                <span class="personal-card-title">
                    ${card.title}
                </span>

                <span class="personal-card-icon">
                    ${personalStatIcon(card.icon)}
                </span>

            </span>

            <strong class="personal-card-value">
                ${Number(card.value || 0).toLocaleString('vi-VN')}
            </strong>

            <span class="personal-card-description">
                ${card.description}
            </span>

        </button>

    `).join('');

    container.setAttribute('aria-busy', 'false');

    // Xử lý nhấn vào từng thẻ

    $$('[data-personal-status]', container).forEach(card => {

        card.addEventListener('click', () => {

            const selected = card.dataset.personalStatus;

            const statusFilter = $('#filter-status');

            statusFilter.value = selected;

            statusFilter.dispatchEvent(
                new Event('change', {
                    bubbles: true
                })
            );

        });

    });
}
let staffDeadlineItems = [];
async function loadReports() {
  $('#search').disabled=false;$('#filter-status').disabled=false;
  if (view === 'groups' && role === 'ADMIN') return window.UitDuplicates.groups();
  const request=++listRequest;
  try {
    const data=await apiQuery('reports',{...reportContext,page:listPage,view,building_id:$('#filter-building').value,floor_id:$('#filter-floor').value,status:$('#filter-status').value,search:$('#search').value});
    if(request!==listRequest)return;
    listPage=data.page;
    renderPersonalStats(data.personalStats);
      $('#report-list').innerHTML=data.items.length?`<div class="table-scroll"><table><thead><tr><th>Báo cáo / sự cố</th><th>Vị trí</th><th>Mức độ</th><th>Trạng thái</th><th>Ngày gửi</th><th></th></tr></thead><tbody>${data.items.map(r=>`<tr><td><strong>${esc(r.title)}</strong>${r.duplicate_of_report_id?'<small>Đã gộp theo BC'+String(r.duplicate_of_report_id).padStart(4,'0')+'</small>':''}<small>#BC${String(r.id).padStart(4,'0')} · ${esc(r.category_name)}</small></td><td>${esc(r.location_name)}<small>${esc(r.building_name)} · ${esc(r.floor_name || 'Không phân tầng')}</small></td><td>${badge(r.incident_urgency || r.urgency)}</td><td>${badge(r.incident_status || r.status)}${reviewHint(r,true)}${r.assignee_name?`<small>${esc(r.assignee_name)}</small>`:''}</td><td><small>${date(r.created_at)}</small></td><td><a class="table-link" href="${link('detail',{id:r.id})}">Xem chi tiết</a></td></tr>`).join('')}</tbody></table></div>${pager(data)}`:empty('Chưa có báo cáo trong danh sách này','Báo cáo phù hợp với bộ lọc sẽ xuất hiện tại đây.');
    labelRows('#report-list');
    if (role === 'TECH_STAFF') {

        staffDeadlineItems = data.items;

        renderStaffDeadlines(staffDeadlineItems);
    }
    $$('[data-page]',$('#report-list')).forEach(b=>b.onclick=()=>{listPage=Number(b.dataset.page);loadReports();});
  } catch(e) {

      if (request !== listRequest) return;

      $('#report-list').innerHTML = empty(
          'Không tải được danh sách',
          e.message
      );

      const statsContainer = $('#personal-stats');

      if (statsContainer) {

          statsContainer.innerHTML = `
              <div class="personal-loading">
                  Không tải được thống kê cá nhân.
                  Vui lòng thử lại.
              </div>
          `;

          statsContainer.setAttribute(
              'aria-busy',
              'false'
            );
      }
  }
}
async function initReports() {
  const m=await getMaster();$('#filter-building').innerHTML='<option value="">Tất cả tòa nhà</option>'+options(m.buildings);
  const statuses=role==='TECH_STAFF'?['ASSIGNED','IN_PROGRESS','RESOLVED','CLOSED']:['PENDING','APPROVED','REJECTED','CANCELLED','DUPLICATE','PENDING_ASSIGNMENT','ASSIGNED','IN_PROGRESS','RESOLVED','CLOSED','OPEN_WORK'];
  if(role==='ADMIN')statuses.push('REVIEW_REQUIRED');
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
  const duplicates = window.UitDuplicates?.attach(form);
  form.onsubmit=e=>{e.preventDefault();submit(form,async()=>{if(upload.busy)throw new Error('Vui lòng đợi tải ảnh hoàn tất.');const r=await api('reports',{...formData(form),...(duplicates?.submission()||{}),media_ids:upload.ids});location.href=link('detail',{id:r.id});});};
}
function pictures(media=[]) {return `<div class="image-grid">${media.map(m=>`<a href="${esc(m.url)}" target="_blank" rel="noopener"><img src="${esc(m.url)}" alt="Ảnh minh chứng"></a>`).join('')}</div>`;}
function reviewHint(r,compact=false) {
  if(compact && r.repair_rating)return `<small class="rating-inline">★ ${Number(r.repair_rating)}/5 sao</small>`;
  if(r.incident_status!=='RESOLVED')return '';
  const flagged=Number(r.needs_review);
  if(compact)return flagged?'<small><strong>Cần admin xem xét</strong></small>':'<small>Chờ xác nhận</small>';
  const message=flagged?'Sinh viên báo chưa xong. Sự cố sẽ không tự đóng. Admin cần xem xét để phân công lại hoặc đóng có lý do.':
    (r.duplicate_of_report_id?'Chờ người gửi báo cáo đại diện xác nhận.':'Chờ sinh viên gửi báo cáo xác nhận.')+
    ' Nếu không có phản hồi, sự cố sẽ tự đóng từ '+date(r.review_due_at)+'.';
  return `<div class="filter-context"><strong>${flagged?'Cần admin xem xét':'Đã sửa · Chờ xác nhận'}</strong><p>${esc(message)}</p></div>`;
}
function ratingSummary(r) {
  if (r.duplicate_of_report_id || r.incident_status!=='CLOSED') return '';
  if (!r.histories.some(h=>h.action==='REPAIR_CONFIRMED')) return '';
  const stars=Number(r.resolution?.rating);
  const self=role==='STUDENT';
  if (!stars) return `<p class="rating-summary">${self?'Bạn':'Sinh viên'} đã xác nhận hoàn thành và không chấm sao.</p>`;
  return `<div class="rating-summary"><strong>${self?'Đánh giá của bạn':'Đánh giá của sinh viên'}</strong>
    <span aria-hidden="true">${'★'.repeat(stars)}${'☆'.repeat(5-stars)}</span>
    <strong>${stars}/5 sao</strong></div>`;
}
function activityTimeline(histories) {
  const events=[...histories].sort((a,b)=>a.created_at.localeCompare(b.created_at)||Number(a.id)-Number(b.id));
  return events.map(h=>{
    const title=h.action==='CREATED'?(h.to_status==='PENDING'?'Gửi báo cáo':'Tạo sự cố'):(labels[h.action]||h.action);
    return `<li><strong>${esc(title)}</strong><small>${esc(h.actor_name)} · ${date(h.created_at)}</small>${h.reason?`<p>${esc(h.reason)}</p>`:''}</li>`;
  }).join('');
}
function repairHistory(r) {
  return r.resolutions.map((z,i)=>`<div class="note-card">
    <h3>Kết quả khắc phục · Lần ${r.resolutions.length-i}</h3>
    <small>${esc(z.technician)} · ${date(z.resolved_at)}</small>
    <p>${esc(z.resolution_note)}</p>${pictures(z.media)}
    ${z.rating?`<strong>Đánh giá của sinh viên · ${Number(z.rating)}/5 ★</strong>`:''}
    ${z.reopen_reason?`<strong>Phản hồi của sinh viên</strong><p>${esc(z.reopen_reason)}</p>${pictures(z.feedback_media)}`:''}
  </div>`).join('');
}
function reviewDialog(action,r,finish) {
  const path=`incidents/${r.incident_id}/${action}`;
  const snapshot={resolution_id:r.resolution.id,needs_review:Number(r.needs_review)};
  if(action==='confirm-repair'){
    modal('Xác nhận hoàn thành',`<p>Bạn đã kiểm tra và sự cố đã được khắc phục? Sau khi xác nhận, sự cố sẽ đóng.</p>
      <fieldset class="repair-rating"><legend>Đánh giá chất lượng sửa chữa (tùy chọn)</legend>
      <input type="hidden" name="rating" value="">
      ${[1,2,3,4,5].map(n=>`<button type="button" data-star="${n}" aria-label="${n} sao" aria-pressed="false">★</button>`).join('')}
      <output aria-live="polite">Chưa đánh giá</output><button type="button" class="clear-rating" hidden>Bỏ chọn</button></fieldset>${actions('Xác nhận hoàn thành')}`,
      f=>finish(path,{...snapshot,...formData(f)}));
    const field=$('.repair-rating input');
    const stars=$$('[data-star]');
    const clear=$('.clear-rating');
    const selectRating=value=>{
      field.value=value;
      clear.hidden=!value;
      stars.forEach(star=>{
        star.setAttribute('aria-pressed',String(star.dataset.star===field.value));
        star.classList.toggle('filled',Number(star.dataset.star)<=Number(field.value));
      });
      $('.repair-rating output').textContent=field.value?field.value+' / 5 sao':'Chưa đánh giá';
    };
    stars.forEach(b=>b.onclick=()=>selectRating(b.dataset.star));
    clear.onclick=()=>selectRating('');
    return;
  }
  const reopen=action==='reopen';
  let upload;
  const help=reopen?(Number(r.reopen_count)>=Number(r.reopen_limit)?'Bạn đã dùng hết lượt tự mở lại. Admin sẽ xem xét phản hồi này.':'Mô tả phần chưa được sửa để kỹ thuật viên kiểm tra lại.'):'Chỉ dùng trong trường hợp đặc biệt. Lý do sẽ được lưu trong lịch sử và hiển thị cho người báo cáo.';
  modal(reopen?'Báo chưa xong':'Đóng cưỡng chế',`<p>${help}</p>
    <label>Lý do (ít nhất 10 ký tự)<textarea name="reason" required minlength="10" maxlength="1000" rows="4"></textarea></label>
    ${reopen?'<label>Ảnh minh chứng (tối đa 3 ảnh)<input id="feedback-images" type="file" multiple accept="image/jpeg,image/png,image/webp"></label><div id="feedback-previews" class="image-grid"></div>':''}
    ${actions(reopen?'Gửi phản hồi':'Xác nhận đóng')}`,f=>{
      if(upload?.busy)throw new Error('Vui lòng đợi tải ảnh.');
      return finish(path,{...snapshot,...formData(f),media_ids:upload?.ids||[]});
    });
  if(reopen)upload=setupUploader($('#feedback-images'),$('#feedback-previews'),3);
}
let detail,detailRequest=0;
// ==========================================
// 06. CẢNH BÁO DEADLINE TRONG TRANG CHI TIẾT
// ==========================================

function renderStaffDeadlineDetail(report) {

    if (role !== 'TECH_STAFF') return;

    const container = document.querySelector(
        '#report-detail'
    );

    if (!container) return;

    // Xóa cảnh báo cũ

    const previous = container.querySelector(
        '.staff-deadline-alert'
    );

    if (previous) {

        previous.remove();
    }

    const info = getDeadlineInfo(report);

    // Chỉ cảnh báo công việc đang mở

    if (!info.active) return;

    let heading = '';

    if (info.type === 'overdue') {

        heading = 'Công việc đã quá hạn';

    } else if (info.type === 'soon') {

        heading = 'Công việc sắp đến hạn';

    } else {

        heading = 'Thời hạn xử lý công việc';
    }

    const deadlineText = formatDeadlineDate(
        report.deadline
    );

    const alertBox = document.createElement('section');

    alertBox.className =
        'staff-deadline-alert deadline-' + info.type;

    alertBox.innerHTML = `

        <div class="deadline-alert-icon">

            ${deadlineIcon(info.type)}

        </div>

        <div class="deadline-alert-content">

            <h3>
                ${esc(heading)}
            </h3>

            <p>
                Hạn xử lý:
                <strong>
                    ${esc(deadlineText)}
                </strong>
            </p>

            <p>
                ${esc(info.message)}
            </p>

        </div>

    `;

    container.prepend(alertBox);
}
async function loadDetail() {
  const requestId=++detailRequest;const r=await api('reports/'+document.body.dataset.report);if(requestId!==detailRequest)return;detail=r;
  let controls='';
  if(role==='STUDENT'&&r.status==='PENDING')controls='<button class="btn danger" data-action="cancel">Hủy báo cáo</button>';
  if(role==='ADMIN'&&r.status==='PENDING')controls='<button class="btn primary" data-action="approve">Duyệt báo cáo</button><button class="btn danger" data-action="reject">Từ chối</button>';
  if(role==='ADMIN'&&r.incident_id&&!r.duplicate_of_report_id&&(!['RESOLVED','CLOSED'].includes(r.incident_status)||Number(r.needs_review)))controls+=`<button class="btn primary" data-action="assign">${r.assignee_id?'Phân công lại':'Phân công kỹ thuật viên'}</button>`;
  if(role==='TECH_STAFF'&&r.incident_status==='ASSIGNED')controls='<button class="btn primary" data-action="accept">Tiếp nhận công việc</button>';
  if(role==='TECH_STAFF'&&r.incident_status==='IN_PROGRESS')controls='<button class="btn secondary" data-action="progress">Ghi tiến độ</button><button class="btn primary" data-action="resolve">Báo đã sửa</button>';
  if(r.incident_status==='RESOLVED'&&!r.duplicate_of_report_id){
    if(role==='STUDENT'&&!Number(r.needs_review)) controls='<button class="btn primary" data-action="confirm-repair">Xác nhận hoàn thành</button><button class="btn secondary" data-action="reopen">Báo chưa xong</button>';
    if(role==='ADMIN') controls+='<button class="btn danger" data-action="force-close">Đóng cưỡng chế</button>';
  }
  $('#report-detail').innerHTML=`<div class="detail-grid"><div><article class="panel detail-panel"><div class="eyebrow">BÁO CÁO #BC${String(r.id).padStart(4,'0')}</div>${badge(r.incident_status||r.status)} <span>${badge(r.incident_urgency||r.urgency)}</span><h2>${esc(r.title)}</h2>${ratingSummary(r)}${r.duplicate_of_report_id?'<div class="filter-context"><strong>Đã gộp trùng với BC'+String(r.duplicate_of_report_id).padStart(4,'0')+'</strong><p>Báo cáo này được xử lý chung. Trạng thái, người phụ trách, ghi chú tiến độ và kết quả bên dưới được đồng bộ từ sự cố đại diện. Nội dung và ảnh bạn đã gửi vẫn được giữ.</p>'+(role==='ADMIN'?'<a href="'+link('detail',{id:r.duplicate_of_report_id})+'">Mở báo cáo đại diện</a>':'')+'</div>':''}${r.grouped_report_count&&!r.duplicate_of_report_id?'<p class="hint">Đang xử lý chung với '+Number(r.grouped_report_count)+' báo cáo trùng.</p>':''}<p class="detail-description">${esc(r.description)}</p><dl class="detail-meta">${[['Vị trí',r.building_name+' · '+r.location_name],['Danh mục',r.category_name],['Người báo cáo',r.student_name],['Ngày gửi',date(r.created_at)],['Thời điểm phát hiện',window.UitDuplicates.period(r.observed_at)],['Phụ trách',r.assignee_name||'Chưa phân công'],['Phòng ban',r.department_name||'—'],['Hạn xử lý',date(r.deadline)]].map(([k,v])=>`<div><dt>${k}</dt><dd>${esc(v)}</dd></div>`).join('')}</dl>${pictures(r.media)}${reviewHint(r)}<div class="action-stack">${controls}</div></article><section class="panel detail-panel"><h2>Tiến độ xử lý</h2><p class="hint">Có ${Number(r.confirmation_count||0)} sinh viên khác xác nhận cùng gặp.${r.recurrence_of_incident_id?' Tái phát từ sự cố #'+Number(r.recurrence_of_incident_id)+'.':''}</p>${r.notes.length?r.notes.map(n=>`<div class="note-card"><p>${esc(n.content)}</p><small>${esc(n.author_name)} · ${date(n.created_at)}</small></div>`).join(''):'<p class="muted">Chưa có ghi chú tiến độ.</p>'}${repairHistory(r)}</section></div><aside><section class="panel detail-panel"><h2>Lịch sử hoạt động</h2><ol class="timeline">${activityTimeline(r.histories)}</ol></section></aside></div>`;
  renderStaffDeadlineDetail(r);
  $$('[data-action]').forEach(b=>b.onclick=()=>detailAction(b.dataset.action).catch(e=>toast(e.message)));
}
async function detailAction(action) {
  const r=detail,m=await getMaster(true);const finish=async(path,data)=>{await api(path,data);master=null;$('#modal').close();toast('Đã cập nhật thành công.');if(document.body.dataset.page==='reports')await loadReports();else await loadDetail();};
  if(['confirm-repair','reopen','force-close'].includes(action))return reviewDialog(action,r,finish);
  if(action==='accept'){await api('incidents/'+r.incident_id+'/accept',{});toast('Đã tiếp nhận công việc.');return loadDetail();}
  if(['cancel','reject','progress'].includes(action)){
    const field=action==='progress'?'content':'reason';modal({cancel:'Hủy báo cáo',reject:'Từ chối báo cáo',progress:'Ghi chú tiến độ'}[action],`<label>${action==='progress'?'Nội dung tiến độ':'Lý do'}<textarea name="${field}" required minlength="${action==='cancel'?3:2}" maxlength="1000" rows="4"></textarea></label>${actions('Xác nhận')}`,f=>finish(action==='progress'?`incidents/${r.incident_id}/progress`:`reports/${r.id}/${action==='reject'?'review':'cancel'}`,{...formData(f),...(action==='reject'?{action:'REJECT'}:{})}));return;
  }
  if(action==='approve') {modal('Duyệt báo cáo',`<p class="hint">Có ${Number(r.confirmation_count||0)} sinh viên khác xác nhận cùng gặp.</p><label>Danh mục<select name="category_id">${options(m.categories,'id','name',r.category_id)}</select></label><label>Mức độ xác nhận<select name="urgency" required><option value="">Chọn mức độ</option>${['CRITICAL','HIGH','MEDIUM','LOW'].map(v=>`<option value="${v}" ${v===r.urgency?'selected':''}>${labels[v]}</option>`).join('')}</select></label><label>Ghi chú<textarea name="reason" maxlength="1000"></textarea></label>${actions('Duyệt & tạo sự cố')}`,f=>finish(`reports/${r.id}/review`,{...formData(f),action:'APPROVE'}));return;}
  if(action==='assign') {
    modal('Phân công kỹ thuật viên',`<label>Phòng ban<select name="department_id" id="assign-department" required><option value="">Chọn phòng ban</option>${options(m.departments,'id','name',r.department_id)}</select></label><label>Kỹ thuật viên<select name="assignee_id" id="assign-staff" required></select></label><p class="hint">Số công việc đang mở giúp cân đối khối lượng. Không giới hạn cứng số việc.</p><label>Hạn xử lý<input type="datetime-local" name="deadline" value="${esc(r.deadline?.replace(' ','T').slice(0,16)||'')}"></label><label>Ghi chú<textarea name="reason" maxlength="500"></textarea></label>${actions('Phân công')}`,f=>finish(`incidents/${r.incident_id}/assign`,{...formData(f),expected_status:r.incident_status,resolution_id:r.resolution?.id||0}));
    const update=()=>{$('#assign-staff').innerHTML='<option value="">Chọn kỹ thuật viên</option>'+m.staff.filter(s=>String(s.department_id)===$('#assign-department').value).map(s=>`<option value="${s.id}">${esc(s.full_name)} · ${s.workload} việc đang mở</option>`).join('');};$('#assign-department').onchange=update;update();return;
  }
  if(action==='resolve') {
    let upload;modal('Báo đã sửa',`<label>Kết quả khắc phục<textarea name="resolution_note" required minlength="5" maxlength="2000" rows="4"></textarea></label><label>Ảnh kết quả (tối đa 5 ảnh)<input id="resolve-images" type="file" multiple accept="image/jpeg,image/png,image/webp"></label><div id="resolve-previews" class="image-grid"></div>${actions('Gửi kết quả sửa chữa')}`,async f=>{if(upload.busy)throw new Error('Vui lòng đợi tải ảnh.');await finish(`incidents/${r.incident_id}/resolve`,{...formData(f),media_ids:upload.ids});});upload=setupUploader($('#resolve-images'),$('#resolve-previews'),5);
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

if(document.body.dataset.page==='confirmations')window.UitDuplicates.mine();

// ==========================================
// 07. CẬP NHẬT THỜI GIAN DEADLINE MỖI PHÚT
// ==========================================

if (
    role === 'TECH_STAFF' &&
    document.body.dataset.page === 'reports'
) {

    const refreshStaffDeadlines = () => {

        if (document.hidden) return;

        if (!staffDeadlineItems.length) return;

        renderStaffDeadlines(staffDeadlineItems);
    };

    setInterval(
        refreshStaffDeadlines,
        60000
    );

    document.addEventListener(
        'visibilitychange',
        refreshStaffDeadlines
    );
}

// ==========================================
// REGISTER - HIỆN / ẨN MẬT KHẨU XÁC NHẬN
// ==========================================

const confirmPasswordField = document.getElementById(
    'confirm-password'
);

const revealConfirmButton = document.getElementById(
    'reveal-confirm'
);

if (confirmPasswordField && revealConfirmButton) {

    revealConfirmButton.addEventListener(
        'click',
        () => {

            const show =
                confirmPasswordField.type === 'password';

            confirmPasswordField.type =
                show ? 'text' : 'password';

            revealConfirmButton.textContent =
                show ? 'Ẩn' : 'Hiện';

            revealConfirmButton.setAttribute(
                'aria-label',

                show
                    ? 'Ẩn mật khẩu xác nhận'
                    : 'Hiện mật khẩu xác nhận'
            );

        }
    );
}

// ==========================================
// REGISTER - CẬP NHẬT ĐIỀU KIỆN MẬT KHẨU
// ==========================================

function updatePasswordRule(id, valid, hasValue) {

    const element = document.getElementById(id);

    if (!element) return;

    const icon = element.querySelector('.rule-icon');

    element.classList.remove(
        'valid',
        'invalid'
    );

    if (!hasValue) {

        icon.textContent = '○';

        return;
    }

    if (valid) {

        element.classList.add('valid');

        icon.textContent = '✓';

    } else {

        element.classList.add('invalid');

        icon.textContent = '○';
    }
}

// ==========================================
// REGISTER - KIỂM TRA MẬT KHẨU
// ==========================================

function validateRegisterPassword() {

    const passwordInput =
        document.getElementById('password');

    const confirmInput =
        document.getElementById('confirm-password');

    const message =
        document.getElementById(
            'password-match-message'
        );

    if (!passwordInput || !confirmInput || !message) {
        return true;
    }

    const password = passwordInput.value;

    const confirmation = confirmInput.value;

    const hasValue = password.length > 0;

    // Kiểm tra mật khẩu

    const validLength =
        Array.from(password).length >= 8;

    const hasLetter =
        /\p{L}/u.test(password);

    const hasNumber =
        /[0-9]/.test(password);

    const validByteLength =
        new TextEncoder().encode(password).length <= 72;

    // Cập nhật từng điều kiện

    updatePasswordRule(
        'rule-length',
        validLength,
        hasValue
    );

    updatePasswordRule(
        'rule-letter',
        hasLetter,
        hasValue
    );

    updatePasswordRule(
        'rule-number',
        hasNumber,
        hasValue
    );

    updatePasswordRule(
        'rule-limit',
        validByteLength,
        hasValue
    );

    const validPassword =
        validLength &&
        hasLetter &&
        hasNumber &&
        validByteLength;

    // Reset thông báo

    confirmInput.classList.remove(
        'input-success',
        'input-error'
    );

    message.classList.remove(
        'match-success',
        'match-error'
    );

    message.textContent = '';

    confirmInput.setCustomValidity('');

    passwordInput.setCustomValidity('');

    // Kiểm tra điều kiện mật khẩu

    if (hasValue && !validPassword) {

        passwordInput.setCustomValidity(
            'Mật khẩu chưa đáp ứng đủ điều kiện.'
        );
    }

    // Chưa nhập xác nhận

    if (!confirmation) {

        return false;
    }

    // Hai mật khẩu không trùng nhau

    if (password !== confirmation) {

        confirmInput.classList.add('input-error');

        message.classList.add('match-error');

        message.textContent =
            '✕ Mật khẩu xác nhận không khớp.';

        confirmInput.setCustomValidity(
            'Mật khẩu xác nhận không khớp.'
        );

        return false;
    }

    // Hai mật khẩu trùng nhau

    confirmInput.classList.add('input-success');

    message.classList.add('match-success');

    message.textContent =
        '✓ Mật khẩu xác nhận trùng khớp.';

    return validPassword;
}

// ==========================================
// REGISTER - REALTIME VALIDATION
// ==========================================

const registerForm = document.querySelector(
    'form[data-auth="register"]'
);

if (registerForm) {

    const registerPassword =
        document.getElementById('password');

    const registerConfirmation =
        document.getElementById('confirm-password');

    if (registerPassword && registerConfirmation) {

        registerPassword.addEventListener(
            'input',
            validateRegisterPassword
        );

        registerConfirmation.addEventListener(
            'input',
            validateRegisterPassword
        );

        registerPassword.addEventListener(
            'change',
            validateRegisterPassword
        );

        registerConfirmation.addEventListener(
            'change',
            validateRegisterPassword
        );

        validateRegisterPassword();
    }
}

// ==========================================
// ACCOUNT - ĐỔI MẬT KHẨU CÁ NHÂN
// ==========================================

(function initAccountPassword() {

    const form = document.getElementById(
        'change-password-form'
    );

    if (!form) return;

    const currentInput = document.getElementById(
        'current-password'
    );

    const newInput = document.getElementById(
        'new-password'
    );

    const confirmInput = document.getElementById(
        'confirm-new-password'
    );

    const matchMessage = document.getElementById(
        'account-match-message'
    );

    // Hiện / ẩn mật khẩu

    form.querySelectorAll(
        '[data-password-target]'
    ).forEach(button => {

        button.addEventListener('click', () => {

            const targetId =
                button.dataset.passwordTarget;

            const input =
                document.getElementById(targetId);

            const show =
                input.type === 'password';

            input.type =
                show ? 'text' : 'password';

            button.textContent =
                show ? 'Ẩn' : 'Hiện';

            button.setAttribute(
                'aria-label',
                (show ? 'Ẩn ' : 'Hiện ') +
                input.labels[0].textContent.trim()
            );
        });
    });

    // ======================================
    // KIỂM TRA ĐIỀU KIỆN MẬT KHẨU
    // ======================================

    function updateRule(id, valid, text, active) {

        const item = document.getElementById(id);

        if (!item) return;

        item.classList.remove(
            'account-valid',
            'account-invalid'
        );

        if (!active) {

            item.textContent = '○ ' + text;

            return;
        }

        item.textContent =
            (valid ? '✓ ' : '○ ') + text;

        item.classList.add(
            valid
                ? 'account-valid'
                : 'account-invalid'
        );
    }

    function validateAccountPassword() {

        const currentPassword =
            currentInput.value;

        const newPassword =
            newInput.value;

        const confirmation =
            confirmInput.value;

        const active = newPassword.length > 0;

        const validLength =
            Array.from(newPassword).length >= 8;

        const hasLetter =
            /\p{L}/u.test(newPassword);

        const hasNumber =
            /[0-9]/.test(newPassword);

        const validLimit =
            new TextEncoder()
                .encode(newPassword).length <= 72;

        const different =
            currentPassword !== '' &&
            newPassword !== currentPassword;

        updateRule(
            'account-rule-length',
            validLength,
            'Ít nhất 8 ký tự',
            active
        );

        updateRule(
            'account-rule-letter',
            hasLetter,
            'Có chữ cái',
            active
        );

        updateRule(
            'account-rule-number',
            hasNumber,
            'Có chữ số',
            active
        );

        updateRule(
            'account-rule-limit',
            validLimit,
            'Tối đa 72 byte',
            active
        );

        updateRule(
            'account-rule-different',
            different,
            'Khác mật khẩu hiện tại',
            active && currentPassword !== ''
        );

        // Reset thông báo

        matchMessage.textContent = '';

        matchMessage.className = '';

        newInput.setCustomValidity('');

        confirmInput.setCustomValidity('');

        const validPassword =
            validLength &&
            hasLetter &&
            hasNumber &&
            validLimit;

        if (active && !validPassword) {

            newInput.setCustomValidity(
                'Mật khẩu mới chưa đáp ứng đủ điều kiện.'
            );

        } else if (
            active &&
            currentPassword &&
            !different
        ) {

            newInput.setCustomValidity(
                'Mật khẩu mới phải khác mật khẩu hiện tại.'
            );
        }

        // Kiểm tra hai mật khẩu mới

        if (confirmation !== '') {

            if (newPassword !== confirmation) {

                matchMessage.textContent =
                    '✕ Mật khẩu xác nhận không khớp.';

                matchMessage.className =
                    'account-invalid';

                confirmInput.setCustomValidity(
                    'Mật khẩu xác nhận không khớp.'
                );

            } else {

                matchMessage.textContent =
                    '✓ Mật khẩu xác nhận trùng khớp.';

                matchMessage.className =
                    'account-valid';
            }
        }

        return (
            validPassword &&
            different &&
            confirmation !== '' &&
            newPassword === confirmation
        );
    }

    // Kiểm tra khi đang nhập

    [
        currentInput,
        newInput,
        confirmInput
    ].forEach(input => {

        input.addEventListener(
            'input',
            validateAccountPassword
        );

        input.addEventListener(
            'change',
            validateAccountPassword
        );
    });

    // ======================================
    // NÚT NHẬP LẠI
    // ======================================

    form.addEventListener('reset', () => {

        setTimeout(() => {

            form.querySelectorAll(
                '[data-password-target]'
            ).forEach(button => {

                const input =
                    document.getElementById(
                        button.dataset.passwordTarget
                    );

                input.type = 'password';

                button.textContent = 'Hiện';

                button.setAttribute(
                    'aria-label',
                    'Hiện ' +
                    input.labels[0].textContent.trim()
                );
            });

            const error =
                form.querySelector('.form-error');

            if (error) {
                error.textContent = '';
            }

            validateAccountPassword();

        }, 0);
    });

    // ======================================
    // GỬI YÊU CẦU ĐỔI MẬT KHẨU
    // ======================================

    form.addEventListener('submit', event => {

        event.preventDefault();

        if (!validateAccountPassword()) {

            form.reportValidity();

            return;
        }

        const submitButton =
            form.querySelector('[type="submit"]');

        if (submitButton.disabled) return;

        submit(form, async () => {

            const result = await api(

                'account/password',

                {
                    current_password:
                        currentInput.value,

                    new_password:
                        newInput.value,

                    confirm_new_password:
                        confirmInput.value
                }
            );

            form.reset();

            window.location.replace(
                result.redirect
            );
        });
    });

    validateAccountPassword();

})();

// ==========================================
// THÔNG BÁO ĐỔI MẬT KHẨU THÀNH CÔNG
// ==========================================

if (
    document.querySelector(
        'form[data-auth="login"]'
    )
) {

    const accountParams =
        new URLSearchParams(
            window.location.search
        );

    if (
        accountParams.get('password_changed') === '1'
    ) {

        const loginForm =
            document.querySelector(
                'form[data-auth="login"]'
            );

        const successNotice =
            document.createElement('div');

        successNotice.className =
            'notice success';

        successNotice.setAttribute(
            'role',
            'status'
        );

        successNotice.textContent =
            'Đổi mật khẩu thành công. Vui lòng đăng nhập lại bằng mật khẩu mới.';

        loginForm.before(successNotice);

        const cleanUrl =
            new URL(window.location.href);

        cleanUrl.searchParams.delete(
            'password_changed'
        );

        window.history.replaceState(
            {},
            '',
            cleanUrl
        );
    }
}