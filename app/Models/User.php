<?php

namespace Models;

use Core\Database as DB;

class User
{
    // ======================================
    // 01. LẤY THÔNG TIN NGƯỜI DÙNG HIỆN TẠI
    // ======================================

    public static function current(): ?array
    {
        if (empty($_SESSION['user_id'])) {
            return null;
        }

        $user = DB::one(
            "SELECT
                u.id,
                u.email,
                u.full_name,
                u.role,
                u.department_id,
                u.is_active,
                u.created_at,
                u.password,
                d.name AS department_name

            FROM users u

            LEFT JOIN departments d
                ON d.id = u.department_id

            WHERE u.id = ?
            AND u.is_active = 1",

            [$_SESSION['user_id']]
        );

        if (!$user) {
            return null;
        }

        // Kiểm tra phiên đăng nhập

        $currentMarker = hash(
            'sha256',
            $user['password']
        );

        if (
            !isset($_SESSION['auth_marker']) ||
            !hash_equals(
                $currentMarker,
                $_SESSION['auth_marker']
            )
        ) {
            unset(
                $_SESSION['user_id'],
                $_SESSION['auth_marker']
            );

            return null;
        }

        // Không trả mật khẩu ra giao diện

        unset($user['password']);

        return $user;
    }

    // ======================================
    // 02. KIỂM TRA PHÂN QUYỀN
    // ======================================

    public static function requireRole(
        array $roles = []
    ): array {

        $user = self::current();

        if (!$user) {
            fail('Vui lòng đăng nhập.', 401);
        }

        if (
            $roles &&
            !in_array($user['role'], $roles, true)
        ) {
            fail(
                'Bạn không có quyền thực hiện thao tác này.',
                403
            );
        }

        return $user;
    }

    // ======================================
    // 03. KIỂM TRA ĐIỀU KIỆN MẬT KHẨU
    // ======================================

    public static function password(
        string $password
    ): void {

        if (
            mb_strlen($password) < 8 ||
            strlen($password) > 72 ||
            !preg_match('/\p{L}/u', $password) ||
            !preg_match('/[0-9]/', $password) ||
            str_contains($password, "\0")
        ) {
            fail(
                'Mật khẩu cần ít nhất 8 ký tự, có chữ và số, tối đa 72 byte.'
            );
        }
    }

    // ======================================
    // 04. KIỂM TRA EMAIL UIT
    // ======================================

    public static function email(
        string $email
    ): string {

        $email = strtolower(trim($email));

        if (
            !filter_var(
                $email,
                FILTER_VALIDATE_EMAIL
            ) ||
            !str_ends_with(
                $email,
                '@gm.uit.edu.vn'
            )
        ) {
            fail(
                'Vui lòng dùng email @gm.uit.edu.vn.'
            );
        }

        return $email;
    }

    // ======================================
    // 05. ĐỔI MẬT KHẨU CÁ NHÂN
    // ======================================

    public static function changePassword(
        int $userId,
        array $data
    ): void {

        // Kiểm tra dữ liệu đầu vào

        $fields = [
            'current_password',
            'new_password',
            'confirm_new_password'
        ];

        foreach ($fields as $field) {

            if (
                !is_string($data[$field] ?? null) ||
                $data[$field] === '' ||
                str_contains($data[$field], "\0")
            ) {
                fail(
                    'Vui lòng nhập đầy đủ thông tin mật khẩu.',
                    422
                );
            }
        }

        $currentPassword =
            $data['current_password'];

        $newPassword =
            $data['new_password'];

        $confirmPassword =
            $data['confirm_new_password'];

        // Giới hạn số lần nhập sai

        $identity = hash(
            'sha256',
            'change-password:' . $userId
        );

        $attempts = DB::one(
            "SELECT COUNT(*) AS total

             FROM login_attempts

             WHERE identity_hash = ?

             AND created_at >
                 DATE_SUB(NOW(), INTERVAL 15 MINUTE)",

            [$identity]
        );

        if ((int) $attempts['total'] >= 5) {

            fail(
                'Bạn đã nhập sai quá nhiều lần. Vui lòng thử lại sau 15 phút.',
                429
            );
        }

        // Lấy mật khẩu hiện tại trong database

        $user = DB::one(
            "SELECT id, password

             FROM users

             WHERE id = ?
             AND is_active = 1",

            [$userId]
        );

        if (!$user) {

            fail(
                'Tài khoản không tồn tại hoặc đã bị khóa.',
                403
            );
        }

        // Kiểm tra mật khẩu hiện tại

        if (
            strlen($currentPassword) > 72 ||
            !password_verify(
                $currentPassword,
                $user['password']
            )
        ) {

            DB::insert(
                'login_attempts',
                [
                    'identity_hash' => $identity
                ]
            );

            fail(
                'Mật khẩu hiện tại không chính xác.',
                403
            );
        }

        // Kiểm tra mật khẩu mới

        self::password($newPassword);

        // Kiểm tra xác nhận mật khẩu

        if ($newPassword !== $confirmPassword) {

            fail(
                'Mật khẩu xác nhận không khớp.',
                422
            );
        }

        // Không cho trùng mật khẩu cũ

        if (
            password_verify(
                $newPassword,
                $user['password']
            )
        ) {

            fail(
                'Mật khẩu mới phải khác mật khẩu hiện tại.',
                422
            );
        }

        // Băm mật khẩu mới

        $newHash = password_hash(
            $newPassword,
            PASSWORD_BCRYPT,
            ['cost' => 12]
        );

        // Cập nhật database

        DB::transaction(
            function () use (
                $userId,
                $user,
                $newHash,
                $identity
            ) {

                $result = DB::query(
                    "UPDATE users

                     SET password = ?

                     WHERE id = ?
                     AND is_active = 1
                     AND BINARY password = ?",

                    [
                        $newHash,
                        $userId,
                        $user['password']
                    ]
                );

                if ($result->rowCount() !== 1) {

                    fail(
                        'Thông tin tài khoản đã thay đổi. Vui lòng đăng nhập lại.',
                        409
                    );
                }

                // Xóa lịch sử nhập sai khi đổi thành công

                DB::query(
                    "DELETE FROM login_attempts
                     WHERE identity_hash = ?",

                    [$identity]
                );
            }
        );
    }
}