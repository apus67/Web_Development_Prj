<?php $roleNames=['ADMIN'=>'Quản trị viên','STUDENT'=>'Sinh viên','TECH_STAFF'=>'Kỹ thuật viên']; $titles=['dashboard'=>'Tổng quan hệ thống','reports'=>$user['role']==='ADMIN'?'Tiếp nhận & điều phối':($user['role']==='TECH_STAFF'?'Công việc của tôi':'Báo cáo của tôi'),'new'=>'Tạo báo cáo sự cố','detail'=>'Chi tiết báo cáo','manage'=>'Quản lý danh mục','account'=>'Tài khoản của tôi','confirmations'=>'Sự cố tôi cùng gặp','media'=>'Thư viện ảnh']; $kind=$_GET['kind']??'categories'; $kindNames=['categories'=>'Danh mục sự cố','departments'=>'Phòng ban','students'=>'Sinh viên','staff'=>'Kỹ thuật viên']; if($page==='manage') { if(!isset($kindNames[$kind])) fail('Không tìm thấy trang.',404); $titles['manage']=$kindNames[$kind]; } ?>
<!doctype html><html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="csrf-token" content="<?=e($_SESSION['csrf'])?>"><title><?=e($titles[$page])?> · UIT FIXED</title><link rel="icon" href="assets/favicon.png"><link rel="stylesheet" href="assets/style.css?v=<?=filemtime(ROOT.'/public/assets/style.css')?>"><script src="assets/dashboard.js?v=<?=filemtime(ROOT.'/public/assets/dashboard.js')?>" defer></script><script src="assets/duplicates.js?v=<?=filemtime(ROOT.'/public/assets/duplicates.js')?>" defer></script><script src="assets/app.js?v=<?=filemtime(ROOT.'/public/assets/app.js')?>" defer></script><script src="assets/notifications.js?v=<?=filemtime(ROOT.'/public/assets/notifications.js')?>" defer></script>
<link rel="stylesheet"
      href="assets/modern.css?v=<?=filemtime(ROOT.'/public/assets/modern.css')?>">
</head><body data-page="<?=e($page)?>" data-role="<?=e($user['role'])?>" data-kind="<?=e($kind)?>" data-report="<?=e($_GET['id']??'')?>"><aside id="navigation" class="sidebar"><button class="icon-button" id="close-menu" aria-label="Đóng menu">×</button><a class="brand" href="<?=e(url())?>"><img src="assets/uit-logo-badge.png" alt="UIT"><span>UIT<span class="brand-light"> FIXED</span></span></a><p class="sidebar-caption">KHÔNG GIAN LÀM VIỆC</p><nav>
<?php $nav=$user['role']==='ADMIN'?[['dashboard','<svg viewBox="0 0 24 24" aria-hidden="true" class="glyph"><path d="M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z"/></svg>','Tổng quan'],['reports','<svg viewBox="0 0 24 24" aria-hidden="true" class="glyph"><path d="M5 3h14v18H5z M9 8h6M9 12h6M9 16h4"/></svg>','Tiếp nhận & điều phối'],['manage','<svg viewBox="0 0 24 24" aria-hidden="true" class="glyph"><path d="M3 3h9l10 10-9 9L3 12z M8 8h.1"/></svg>','Danh mục sự cố','categories'],['manage','<svg viewBox="0 0 24 24" aria-hidden="true" class="glyph"><path d="M4 21V3h12v18M16 10h5v11H2M8 7h4M8 11h4M8 15h4"/></svg>','Phòng ban','departments'],['manage','<svg viewBox="0 0 24 24" aria-hidden="true" class="glyph"><path d="M4 21v-2a5 5 0 0 1 5-5h6a5 5 0 0 1 5 5v2M8 7a4 4 0 1 0 8 0 4 4 0 1 0-8 0"/></svg>','Kỹ thuật viên','staff'],['manage','<svg viewBox="0 0 24 24" aria-hidden="true" class="glyph"><path d="M2 9l10-5 10 5-10 5zM6 11v6q6 5 12 0v-6M22 9v7"/></svg>','Sinh viên','students']]:[['reports','<svg viewBox="0 0 24 24" aria-hidden="true" class="glyph"><path d="M5 3h14v18H5z M9 8h6M9 12h6M9 16h4"/></svg>',$user['role']==='STUDENT'?'Báo cáo của tôi':'Công việc của tôi']]; if($user['role']==='STUDENT')$nav[]=['new','<svg viewBox="0 0 24 24" aria-hidden="true" class="glyph"><path d="M12 4v16M4 12h16"/></svg>','Tạo báo cáo']; foreach($nav as $n): ?><a class="nav-item <?=($page===$n[0]&&(!isset($n[3])||$kind===$n[3]))?'active':''?>" href="<?=e(url($n[0],isset($n[3])?['kind'=>$n[3]]:[]))?>"><span class="nav-icon"><?=$n[1]?></span><?=e($n[2])?></a><?php endforeach?><?php if($user['role']==='STUDENT'):?>
<a class="nav-item <?=$page==='confirmations'?'active':''?>"
   href="<?=e(url('confirmations'))?>">

    <span class="nav-icon">

        <svg
            viewBox="0 0 24 24"
            aria-hidden="true"
            class="glyph">

            <path d="
                M16 21v-2
                a4 4 0 0 0-4-4H6
                a4 4 0 0 0-4 4v2
            "/>

            <circle
                cx="9"
                cy="7"
                r="4"
            />

            <path d="
                M22 21v-2
                a4 4 0 0 0-3-3.87
                M16 3.13
                a4 4 0 0 1 0 7.75
            "/>

        </svg>

    </span>

    Sự cố tôi cùng gặp

</a>
<?php endif?><div class="nav-divider"></div><a class="nav-item <?=$page==='media'?'active':''?>" href="<?=e(url('media'))?>"><span class="nav-icon"><svg viewBox="0 0 24 24" aria-hidden="true" class="glyph"><path d="M3 4h18v16H3zM3 17l6-6 4 4 3-3 5 5M15 8h.1"/></svg></span>Thư viện ảnh</a><a class="nav-item <?=$page==='account'?'active':''?>" href="<?=e(url('account'))?>"><span class="nav-icon"><svg viewBox="0 0 24 24" aria-hidden="true" class="glyph"><path d="M2 12a10 10 0 1 0 20 0 10 10 0 1 0-20 0M9 9a3 3 0 1 0 6 0 3 3 0 1 0-6 0M5 19q7-10 14 0"/></svg></span>Tài khoản</a></nav><div class="sidebar-bottom"><div class="school-mark">UIT</div><p>Trường Đại học<br>Công nghệ Thông tin</p><small>ĐHQG TP. Hồ Chí Minh</small></div></aside><div class="scrim"></div><div class="workspace"><header class="topbar"><button class="icon-button" id="mobile-menu" aria-controls="navigation" aria-expanded="false" aria-label="Mở menu">☰</button><div class="breadcrumb">Không gian làm việc <span>/</span> <strong><?=e($titles[$page])?></strong></div><div class="user-menu"><button type="button" id="bell" aria-label="Thông báo" aria-controls="inbox" aria-expanded="false">
<svg viewBox="0 0 24 24" aria-hidden="true" class="glyph"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21a3 3 0 0 0 4 0M12 2v1"/></svg><span id="bell-count" hidden></span></button><div class="avatar"><?=e(mb_substr($user['full_name'],0,1))?></div><div><strong><?=e($user['full_name'])?></strong><small><?=e($roleNames[$user['role']])?></small></div><button class="logout" data-logout>Đăng xuất</button></div></header>
<section id="inbox" class="panel" aria-label="Thông báo" hidden>
  <div class="inbox-head"><h2>Thông báo</h2><button type="button" id="read-all">Đánh dấu tất cả đã đọc</button><button id="close-inbox" type="button" aria-label="Đóng thông báo">×</button></div>
  <p id="inbox-status" role="status">Đang tải…</p>
  <div id="inbox-list"></div>
  <div class="inbox-footer"><button type="button" id="inbox-more">Xem tất cả thông báo</button>
    <div id="inbox-pager" hidden><button type="button" id="inbox-prev">Trước</button><span></span><button type="button" id="inbox-next">Sau</button></div>
  </div>
</section><main class="main-content"><div class="page-heading"><div><div class="eyebrow">UIT FIXED / <?=e($roleNames[$user['role']])?></div><h1><?=e($titles[$page])?></h1><p class="muted"><?=e(match($page){'dashboard'=>'Theo dõi tình hình cơ sở vật chất và hiệu quả xử lý sự cố.',
'reports' => match($user['role']) {

    'STUDENT' =>
        'Theo dõi các sự cố bạn đã báo cáo và xác nhận kết quả sửa chữa.',

    'TECH_STAFF' =>
        'Tiếp nhận công việc, cập nhật tiến độ và hoàn tất sửa chữa.',

    'ADMIN' =>
        'Tiếp nhận, phân loại và điều phối sự cố cơ sở vật chất.',

    default =>
        'Theo dõi thông tin và tiến độ xử lý sự cố.'
},
'new'=>'Mô tả hiện trạng để đội ngũ kỹ thuật hỗ trợ bạn tốt hơn.','manage'=>'Cập nhật thông tin và quản lý trạng thái hoạt động.','detail'=>'Theo dõi toàn bộ hành trình tiếp nhận và khắc phục.','media'=>'Ảnh tạm chưa gắn vào báo cáo hoặc kết quả sửa chữa.','confirmations'=>'Theo dõi những sự cố bạn đã xác nhận cùng gặp.',default=>'Thông tin tài khoản và quyền truy cập của bạn.'})?></p></div><?php if($page==='reports'&&$user['role']==='STUDENT'):?><a class="btn primary" href="<?=e(url('new'))?>">＋ Tạo báo cáo</a><?php endif?><?php if($page==='manage'):?><button class="btn primary" id="create-record">＋ Thêm mới</button><?php endif?></div>
<?php if($page==='dashboard'):?><div class="toolbar"><label>Thời gian<select id="stats-days"><option value="7">7 ngày qua</option><option value="30" selected>30 ngày qua</option><option value="90">90 ngày qua</option><option value="0">Toàn thời gian</option></select></label><label>Phạm vi phân tích<select id="stats-scope"><option value="all">Tất cả trạng thái</option><option value="active">Chờ duyệt & đã duyệt</option><option value="approved">Đã duyệt</option></select></label><button id="refresh-dashboard" class="btn secondary" type="button">Làm mới</button></div><p id="dashboard-status" class="hint" role="status"></p><div id="dashboard" aria-live="polite"><div class="loading">Đang tải thống kê…</div></div>
<?php elseif($page==='reports'):?>
<?php if (in_array(
    $user['role'],
    ['STUDENT', 'TECH_STAFF'],
    true
)): ?>

    <section
        class="personal-overview"
        aria-label="Thống kê cá nhân">

        <div
            id="personal-stats"
            class="personal-stats"
            aria-live="polite"
            aria-busy="true">

            <div class="personal-loading">
                Đang tải thống kê…
            </div>

        </div>

        <div class="personal-stats-note">

            <?php if ($user['role'] === 'STUDENT'): ?>

                Chọn một thẻ để lọc báo cáo của bạn.

            <?php else: ?>

                Chọn một thẻ để lọc công việc được giao.

            <?php endif; ?>

        </div>

    </section>

<?php endif; ?>
  <div class="panel"><div class="tabs" id="queue-tabs"><?php if($user['role']==='ADMIN'):?><button data-view="groups" class="selected">Gom báo cáo tương tự</button><button data-view="pending">Danh sách thường</button><button data-view="incidents">Điều phối sự cố</button><button data-view="all">Tất cả báo cáo</button><?php else:?><span class="panel-title"><?=$user['role']==='STUDENT'?'Danh sách báo cáo':'Danh sách công việc'?></span><?php endif?></div><div class="filters"><input id="search" placeholder="Tìm tiêu đề, phòng…" aria-label="Tìm kiếm"><select id="filter-building" aria-label="Tòa nhà"><option value="">Tất cả tòa nhà</option></select><select id="filter-floor" aria-label="Tầng"><option value="">Tất cả tầng</option></select><select id="filter-status" aria-label="Trạng thái"><option value="">Tất cả trạng thái</option></select></div><div id="report-list" aria-live="polite"><div class="loading">Đang tải danh sách…</div></div></div>
<?php elseif($page==='new'):?><div class="form-layout"><form id="report-form" class="panel form-panel"><div class="form-error" role="alert"></div><section><h2>Vị trí sự cố</h2><p class="muted">Chọn tòa nhà và phòng học cần hỗ trợ.</p><div class="form-row"><label>Tòa nhà<select name="building_id" id="building" required></select></label><label>Tầng<select id="floor"></select></label><label>Phòng / khu vực<select name="location_id" id="location" required></select></label></div></section><section><h2>Thông tin hiện trạng</h2><div class="form-row"><label>Danh mục<select name="category_id" id="category" required></select></label><label>Mức độ đề xuất<select name="urgency"><option value="">Để quản trị viên xác định</option><option value="LOW">Thấp</option><option value="MEDIUM">Trung bình</option><option value="HIGH">Cao</option><option value="CRITICAL">Khẩn cấp</option></select></label></div><label>Tiêu đề<input name="title" minlength="5" maxlength="160" required placeholder="Ví dụ: Máy chiếu phòng A205 không nhận tín hiệu"></label><label>Mô tả chi tiết<textarea name="description" minlength="10" maxlength="3000" rows="5" required placeholder="Thiết bị gặp vấn đề gì? Sự cố ảnh hưởng như thế nào?"></textarea></label><div class="form-row"><label>Ngày phát hiện (không bắt buộc)<input type="date" name="observed_day" max="<?=date('Y-m-d')?>"></label><label>Buổi phát hiện<select name="observed_period"><option value="">Không rõ</option><option value="AM">Sáng (00:00–12:00)</option><option value="PM">Chiều (12:00–24:00)</option></select></label></div><div id="duplicate-notice" aria-live="polite"></div></section><section><h2>Hình ảnh hiện trường</h2><p class="muted">Tối đa 3 ảnh JPG, PNG hoặc WebP. Mỗi ảnh không quá 5 MB.</p><div class="upload-zone"><span><svg viewBox="0 0 24 24" aria-hidden="true" class="glyph"><path d="M3 4h18v16H3zM3 17l6-6 4 4 3-3 5 5M15 8h.1"/></svg></span><label>Chọn ảnh minh họa<input type="file" id="report-images" accept="image/jpeg,image/png,image/webp" multiple></label></div><div class="image-grid" id="report-previews"></div></section><div class="form-actions"><a class="btn secondary" href="<?=e(url('reports'))?>">Hủy</a><button class="btn primary" type="submit">Gửi báo cáo</button></div></form><aside class="help-panel"><span class="help-icon">i</span><h2>Một báo cáo rõ ràng<br>giúp xử lý nhanh hơn</h2><p>Chọn đúng vị trí, mô tả cụ thể dấu hiệu và đính kèm ảnh hiện trường nếu có.</p><ol><li>Ban quản trị tiếp nhận và duyệt</li><li>Phân công kỹ thuật viên phù hợp</li><li>Theo dõi tiến độ ngay tại đây</li></ol><div class="help-bottom">Cảm ơn bạn đã góp phần giữ gìn môi trường học tập tại UIT.</div></aside></div>
<?php elseif($page==='confirmations'):?><div id="confirmation-list" aria-live="polite"></div>
<?php elseif($page==='detail'):?><div id="report-detail"><div class="loading">Đang tải chi tiết…</div></div>
<?php elseif($page==='manage'):?><div class="panel"><div class="filters"><input id="manage-search" placeholder="Tìm kiếm theo tên hoặc email…" aria-label="Tìm kiếm"><select id="manage-active" aria-label="Trạng thái"><option value="">Tất cả trạng thái</option><option value="1">Đang hoạt động</option><option value="0">Ngừng hoạt động</option></select></div><div id="manage-list"></div></div>
<?php elseif($page==='media'):?><div class="panel form-panel"><label>Tải ảnh lên Cloudinary<input type="file" id="library-upload" accept="image/jpeg,image/png,image/webp"></label><div id="media-list" class="image-grid"></div></div>
<?php else:?><div class="panel profile"><div class="avatar large"><?=e(mb_substr($user['full_name'],0,1))?></div><h2><?=e($user['full_name'])?></h2><p><?=e($user['email'])?></p><span class="badge blue"><?=e($roleNames[$user['role']])?></span><dl><dt>Phòng ban</dt><dd><?=e($user['department_name']?:'Không áp dụng')?></dd><dt>Trạng thái</dt><dd>Đang hoạt động</dd></dl></div><?php endif?>
</main><footer class="page-footer">UIT FIXED <span>Hệ thống quản lý sự cố cơ sở vật chất</span></footer></div><dialog id="modal"><div class="modal-heading"><h2 id="modal-title"></h2><button class="icon-button" data-close aria-label="Đóng">×</button></div><div id="modal-content"></div></dialog><div id="toast" role="status"></div></body></html>
