<?php

$accountRole = $roleNames[$user['role']];

$accountEmail = $user['email'];

$accountName = $user['full_name'];

$accountDepartment =
    $user['department_name'] ?: 'Không áp dụng';

$accountCreated =
    !empty($user['created_at'])
        ? date(
            'd/m/Y',
            strtotime($user['created_at'])
        )
        : 'Chưa có thông tin';

$accountAvatar = mb_strtoupper(
    mb_substr($accountName, 0, 1)
);

?>

<div class="account-grid">

    <!-- =====================================
         THÔNG TIN CÁ NHÂN
         ===================================== -->

    <section class="account-card account-profile">

        <div class="account-profile-header">

            <div class="account-avatar">

                <?= e($accountAvatar) ?>

            </div>

            <h2>
                <?= e($accountName) ?>
            </h2>

            <p class="account-email">

                <?= e($accountEmail) ?>

            </p>

            <span class="account-role">

                <?= e($accountRole) ?>

            </span>

        </div>

        <div class="account-divider"></div>

        <h3 class="account-section-title">

            Thông tin cá nhân

        </h3>

        <dl class="account-information">

            <div class="account-information-row">

                <dt>Họ và tên</dt>

                <dd>
                    <?= e($accountName) ?>
                </dd>

            </div>

            <div class="account-information-row">

                <dt>Email</dt>

                <dd>
                    <?= e($accountEmail) ?>
                </dd>

            </div>

            <div class="account-information-row">

                <dt>Vai trò</dt>

                <dd>
                    <?= e($accountRole) ?>
                </dd>

            </div>

            <?php if ($user['role'] !== 'STUDENT'): ?>

                <div class="account-information-row">

                    <dt>Phòng ban</dt>

                    <dd>
                        <?= e($accountDepartment) ?>
                    </dd>

                </div>

            <?php endif; ?>

            <div class="account-information-row">

                <dt>Ngày tạo tài khoản</dt>

                <dd>
                    <?= e($accountCreated) ?>
                </dd>

            </div>

            <div class="account-information-row">

                <dt>Trạng thái</dt>

                <dd>

                    <span class="account-active">

                        Đang hoạt động

                    </span>

                </dd>

            </div>

        </dl>

        <div class="account-support">

            Liên hệ quản trị viên nếu bạn cần
            điều chỉnh thông tin cá nhân.

        </div>

    </section>

    <!-- =====================================
         BẢO MẬT TÀI KHOẢN
         ===================================== -->

    <section class="account-card account-security">

        <div class="security-heading">

            <div class="security-icon">

                <svg
                    width="24"
                    height="24"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.8"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    aria-hidden="true">

                    <rect
                        x="4"
                        y="11"
                        width="16"
                        height="10"
                        rx="2">
                    </rect>

                    <path d="
                        M8 11V7
                        a4 4 0 0 1 8 0
                        v4">
                    </path>

                    <path d="M12 15v2"></path>

                </svg>

            </div>

            <div>

                <h2>Bảo mật tài khoản</h2>

                <p>
                    Quản lý mật khẩu đăng nhập của bạn.
                </p>

            </div>

        </div>

        <div class="account-divider"></div>

        <h3 class="account-section-title">

            Đổi mật khẩu

        </h3>

        <form
            id="change-password-form"
            method="post"
            action="<?= e(url('api/account/password')) ?>">

            <input
                type="hidden"
                name="_csrf"
                value="<?= e($_SESSION['csrf']) ?>">

            <input
                type="hidden"
                name="username"
                autocomplete="username"
                value="<?= e($accountEmail) ?>">

            <!-- Thông báo lỗi -->

            <div
                class="form-error"
                role="alert"></div>

            <!-- Mật khẩu hiện tại -->

            <div class="account-form-group">

                <label for="current-password">

                    Mật khẩu hiện tại

                </label>

                <div class="account-password-field">

                    <input
                        id="current-password"
                        type="password"
                        name="current_password"
                        required
                        autocomplete="current-password"
                        placeholder="Nhập mật khẩu hiện tại">

                    <button
                        type="button"
                        class="account-reveal"
                        data-password-target="current-password"
                        aria-label="Hiện mật khẩu hiện tại">

                        Hiện

                    </button>

                </div>

            </div>

            <!-- Mật khẩu mới -->

            <div class="account-form-group">

                <label for="new-password">

                    Mật khẩu mới

                </label>

                <div class="account-password-field">

                    <input
                        id="new-password"
                        type="password"
                        name="new_password"
                        required
                        minlength="8"
                        autocomplete="new-password"
                        placeholder="Nhập mật khẩu mới">

                    <button
                        type="button"
                        class="account-reveal"
                        data-password-target="new-password"
                        aria-label="Hiện mật khẩu mới">

                        Hiện

                    </button>

                </div>

            </div>

            <!-- Điều kiện mật khẩu -->

            <div class="account-password-rules">

                <div id="account-rule-length">

                    ○ Ít nhất 8 ký tự

                </div>

                <div id="account-rule-letter">

                    ○ Có chữ cái

                </div>

                <div id="account-rule-number">

                    ○ Có chữ số

                </div>

                <div id="account-rule-limit">

                    ○ Tối đa 72 byte

                </div>

                <div id="account-rule-different">

                    ○ Khác mật khẩu hiện tại

                </div>

            </div>

            <!-- Xác nhận mật khẩu mới -->

            <div class="account-form-group">

                <label for="confirm-new-password">

                    Xác nhận mật khẩu mới

                </label>

                <div class="account-password-field">

                    <input
                        id="confirm-new-password"
                        type="password"
                        name="confirm_new_password"
                        required
                        minlength="8"
                        autocomplete="new-password"
                        placeholder="Nhập lại mật khẩu mới">

                    <button
                        type="button"
                        class="account-reveal"
                        data-password-target="confirm-new-password"
                        aria-label="Hiện mật khẩu xác nhận">

                        Hiện

                    </button>

                </div>

                <div
                    id="account-match-message"
                    aria-live="polite"></div>

            </div>

            <!-- Ghi chú bảo mật -->

            <div class="account-security-note">

                Sau khi đổi mật khẩu thành công,
                bạn cần đăng nhập lại trên các thiết bị.

            </div>

            <!-- Nút thao tác -->

            <div class="account-actions">

                <button
                    type="reset"
                    class="btn secondary">

                    Nhập lại

                </button>

                <button
                    type="submit"
                    class="btn primary">

                    Cập nhật mật khẩu

                </button>

            </div>

        </form>

    </section>

</div>