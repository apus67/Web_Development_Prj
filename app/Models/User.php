<?php
namespace Models;
use Core\Database as DB;
class User {
    public static function current(): ?array {
        if (empty($_SESSION['user_id'])) return null;
        return DB::one('SELECT u.id,u.email,u.full_name,u.role,u.department_id,u.is_active,d.name department_name FROM users u LEFT JOIN departments d ON d.id=u.department_id WHERE u.id=? AND u.is_active=1',[$_SESSION['user_id']]);
    }
    public static function requireRole(array $roles=[]): array {
        $u=self::current(); if (!$u) fail('Vui lòng đăng nhập.',401);
        if ($roles && !in_array($u['role'],$roles,true)) fail('Bạn không có quyền thực hiện thao tác này.',403);
        return $u;
    }
    public static function password(string $password): void {
        if (mb_strlen($password)<8 || strlen($password)>72 || !preg_match('/\p{L}/u',$password) || !preg_match('/[0-9]/',$password)) fail('Mật khẩu cần ít nhất 8 ký tự, có chữ và số, tối đa 72 byte.');
    }
    public static function email(string $email): string {
        $email=strtolower(trim($email));
        if (!filter_var($email,FILTER_VALIDATE_EMAIL) || !str_ends_with($email,'@gm.uit.edu.vn')) fail('Vui lòng dùng email @gm.uit.edu.vn.');
        return $email;
    }
}
