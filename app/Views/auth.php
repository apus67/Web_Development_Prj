<!DOCTYPE html>
<html lang="vi">

<head>

    <meta charset="utf-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1">

    <meta
        name="csrf-token"
        content="<?= e($_SESSION['csrf']) ?>">

    <title>
        <?= $route === 'register' ? 'Đăng ký' : 'Đăng nhập' ?>
        · UIT FIXED
    </title>

    <link
        rel="icon"
        href="assets/favicon.png">

    <link
        rel="stylesheet"
        href="assets/style.css?v=<?= filemtime(ROOT.'/public/assets/style.css') ?>">

    <script
        src="assets/app.js?v=<?= filemtime(ROOT.'/public/assets/app.js') ?>"
        defer>
    </script>

</head>

<body class="auth-body">

    <main class="auth-grid">

        <!-- =====================================
             PHẦN GIỚI THIỆU BÊN TRÁI
             ===================================== -->

        <section class="auth-story">

            <!-- Logo UIT FIXED -->

            <a class="brand" href="<?= e(url()) ?>">

                <img
                    src="assets/uit-logo-badge.png"
                    alt="UIT">

                <span>
                    UIT<span class="brand-light"> FIXED</span>
                </span>

            </a>

            <!-- Nội dung giới thiệu -->

            <div class="story-main">

                <h1>
                    Một báo cáo nhỏ.
                    <br>
                    <span>Một thay đổi lớn.</span>
                </h1>

                <p>
                    Gửi phản ánh về cơ sở vật chất tại UIT
                    và theo dõi tiến độ khắc phục ngay tại đây.
                </p>

                <img
                    class="campus"
                    src="assets/campus.svg"
                    alt="">

            </div>

            <!-- Footer -->

            <footer>
                Trường Đại học Công nghệ Thông tin · ĐHQG TP.HCM
            </footer>

        </section>

        <!-- =====================================
             FORM ĐĂNG NHẬP / ĐĂNG KÝ
             ===================================== -->

        <section class="auth-form">

            <div class="auth-box">

                <div class="eyebrow">
                    UIT FIXED
                </div>

                <!-- Tiêu đề -->

                <h2>
                    <?= $route === 'register'
                        ? 'Tạo tài khoản'
                        : 'Chào mừng trở lại'
                    ?>
                </h2>

                <!-- Mô tả -->

                <p class="muted">

                    <?= $route === 'register'
                        ? 'Đăng ký bằng email sinh viên UIT của bạn.'
                        : 'Đăng nhập để tiếp tục công việc của bạn.'
                    ?>

                </p>

                <!-- Thông báo đăng ký thành công -->

                <?php if (
                    $route === 'login'
                    && isset($_GET['registered'])
                ): ?>

                    <div class="notice success">

                        Đăng ký thành công.
                        Bạn có thể đăng nhập ngay.

                    </div>

                <?php endif; ?>

                <!-- =====================================
                     BẮT ĐẦU FORM
                     ===================================== -->

                <form
                    data-auth="<?= e($route) ?>"
                    method="post">

                    <!-- Hiển thị lỗi -->

                    <div
                        class="form-error"
                        role="alert"></div>

                    <!-- HỌ TÊN - CHỈ HIỆN KHI ĐĂNG KÝ -->

                    <?php if ($route === 'register'): ?>

                        <label>

                            Họ và tên

                            <input
                                type="text"
                                name="full_name"
                                required
                                minlength="2"
                                maxlength="100"
                                autocomplete="name"
                                placeholder="Nguyễn Văn An">

                        </label>

                    <?php endif; ?>

                    <!-- EMAIL -->

                    <label>

                        Email

                        <input
                            type="email"
                            name="email"
                            required
                            maxlength="190"
                            autocomplete="username"
                            placeholder="mssv@gm.uit.edu.vn">

                    </label>

                    <!-- MẬT KHẨU -->

                    <label for="password">

                        Mật khẩu

                    </label>

                    <div class="password">

                        <input
                            id="password"
                            type="password"
                            name="password"
                            required
                            minlength="8"
                            autocomplete="<?= $route === 'register'
                                ? 'new-password'
                                : 'current-password'
                            ?>"
                            placeholder="Nhập mật khẩu của bạn">

                        <button
                            type="button"
                            id="reveal"
                            aria-label="Hiện mật khẩu">

                            Hiện

                        </button>

                    </div>

                    <!-- =====================================
                         ĐIỀU KIỆN VÀ XÁC NHẬN MẬT KHẨU
                         CHỈ HIỆN KHI ĐĂNG KÝ
                         ===================================== -->

                    <?php if ($route === 'register'): ?>

                        <!-- Điều kiện mật khẩu -->

                        <div class="password-requirements">

                            <div
                                class="password-rule"
                                id="rule-length">

                                <span class="rule-icon">
                                    ○
                                </span>

                                Ít nhất 8 ký tự

                            </div>

                            <div
                                class="password-rule"
                                id="rule-letter">

                                <span class="rule-icon">
                                    ○
                                </span>

                                Có chữ cái

                            </div>

                            <div
                                class="password-rule"
                                id="rule-number">

                                <span class="rule-icon">
                                    ○
                                </span>

                                Có chữ số

                            </div>

                            <div
                                class="password-rule"
                                id="rule-limit">

                                <span class="rule-icon">
                                    ○
                                </span>

                                Tối đa 72 byte

                            </div>

                        </div>

                        <!-- Xác nhận mật khẩu -->

                        <label for="confirm-password">

                            Xác nhận mật khẩu

                        </label>

                        <div class="password confirm-password-wrapper">

                            <input
                                id="confirm-password"
                                type="password"
                                name="confirm_password"
                                required
                                minlength="8"
                                autocomplete="new-password"
                                placeholder="Nhập lại mật khẩu của bạn"
                                aria-describedby="password-match-message">

                            <button
                                type="button"
                                id="reveal-confirm"
                                aria-label="Hiện mật khẩu xác nhận">

                                Hiện

                            </button>

                        </div>

                        <!-- Thông báo kiểm tra mật khẩu -->

                        <div
                            id="password-match-message"
                            class="password-match-message"
                            aria-live="polite"></div>

                    <?php endif; ?>

                    <!-- =====================================
                         NÚT ĐĂNG NHẬP / ĐĂNG KÝ
                         ===================================== -->

                    <button
                        class="btn primary full"
                        type="submit">

                        <?= $route === 'register'
                            ? 'Tạo tài khoản'
                            : 'Đăng nhập'
                        ?>

                    </button>

                </form>

                <!-- =====================================
                     CHUYỂN ĐỔI ĐĂNG NHẬP / ĐĂNG KÝ
                     ===================================== -->

                <p class="auth-switch">

                    <?= $route === 'register'
                        ? 'Đã có tài khoản?'
                        : 'Bạn là sinh viên mới?'
                    ?>

                    <a href="<?= e(
                        url(
                            $route === 'register'
                                ? 'login'
                                : 'register'
                        )
                    ) ?>">

                        <?= $route === 'register'
                            ? 'Đăng nhập'
                            : 'Đăng ký tài khoản'
                        ?>

                    </a>

                </p>

                <!-- Ghi chú -->

                <div class="auth-note">

                    Dành cho sinh viên, quản trị viên
                    và kỹ thuật viên UIT.

                </div>

            </div>

        </section>

    </main>

    <!-- Thông báo hệ thống -->

    <div id="toast" role="status"></div>

</body>

</html>