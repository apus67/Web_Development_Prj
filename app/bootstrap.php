<?php
declare(strict_types=1);
define('ROOT', dirname(__DIR__));
date_default_timezone_set('Asia/Ho_Chi_Minh');
foreach (file(ROOT . '/.env.php-local', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
    if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
    [$key, $value] = explode('=', $line, 2);
    $_ENV[trim($key)] = trim($value, " \t\n\r\0\x0B\"'");
}
spl_autoload_register(function (string $class): void {
    $path = ROOT . '/app/' . str_replace('\\', '/', $class) . '.php';
    if (is_file($path)) require $path;
});
function env(string $key, string $default = ''): string { return $_ENV[$key] ?? $default; }
function e(mixed $value): string { return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8'); }
function url(string $route = '', array $params = []): string { return './index.php?' . http_build_query(['r' => $route] + $params); }
function fail(string $message, int $code = 422): never { throw new \Core\HttpError($message, $code); }
function textInput(array $data, string $key, int $min, int $max): string {
    $value = trim((string)($data[$key] ?? ''));
    if (mb_strlen($value) < $min || mb_strlen($value) > $max) fail("Trường {$key} cần từ {$min} đến {$max} ký tự.");
    return $value;
}
