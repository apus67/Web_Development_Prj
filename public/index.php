<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
ini_set('session.use_strict_mode','1');
session_name('UITFIXED');
session_set_cookie_params(['httponly'=>true,'samesite'=>'Lax','secure'=>!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off','path'=>'/']);
session_start();
$_SESSION['csrf']??=bin2hex(random_bytes(32));
header('X-Content-Type-Options: nosniff'); header('X-Frame-Options: DENY'); header('Referrer-Policy: same-origin'); header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'self'; img-src 'self' https://res.cloudinary.com blob: data:; style-src 'self' 'unsafe-inline'; script-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'");
$route=trim((string)($_GET['r']??''),'/'); $api=str_starts_with($route,'api/');
try {
    if ($api) { header('Content-Type: application/json; charset=utf-8'); $result=(new \Controllers\ApiController())->run(substr($route,4)); echo json_encode(['data'=>$result],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR); exit; }
    $user=\Models\User::current();
    if (!$user && !in_array($route,['login','register'])) { header('Location: '.url('login')); exit; }
    if ($user && in_array($route,['login','register',''])) { header('Location: '.url($user['role']==='ADMIN'?'dashboard':'reports')); exit; }
    $allowed=['STUDENT'=>['reports','new','detail','account','media','confirmations'],'TECH_STAFF'=>['reports','detail','account','media'],'ADMIN'=>['dashboard','reports','detail','manage','account','media']];
    if ($user && !in_array($route,$allowed[$user['role']],true)) fail('Trang không tồn tại hoặc bạn không có quyền truy cập.',403);
    if (!$user) require ROOT.'/app/Views/auth.php';
    else { $page=$route; require ROOT.'/app/Views/layout.php'; }
} catch (\Throwable $ex) {
    $code=$ex instanceof \Core\HttpError ? $ex->getCode() : 500;
    if ($code<400 || $code>599) $code=500;
    http_response_code($code); $message=$code===500?'Hệ thống tạm thời chưa sẵn sàng. Vui lòng thử lại.':$ex->getMessage();
    if ($code===500) error_log((string)$ex);
    if ($api) { header('Content-Type: application/json; charset=utf-8'); echo json_encode(['error'=>$message],JSON_UNESCAPED_UNICODE); }
    else { echo '<!doctype html><html lang="vi"><meta charset="utf-8"><title>UIT FIXED</title><body><h1>'.e($message).'</h1><a href="'.e(url()).'">Về trang chính</a></body></html>'; }
}
