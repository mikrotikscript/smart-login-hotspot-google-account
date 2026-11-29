<?php
declare(strict_types=1);

function loadEnvFile(string $path): void {
    if (!is_file($path)) return;
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key); $value = trim($value);
        if (strlen($value) >= 2 && (($value[0] === '"' && str_ends_with($value, '"')) || ($value[0] === "'" && str_ends_with($value, "'")))) $value = substr($value, 1, -1);
        if (getenv($key) === false) putenv($key . '=' . $value);
    }
}
function envv(string $key, ?string $default = null): ?string { $v = getenv($key); return $v === false ? $default : $v; }
function appKey(): string {
    $key = (string)envv('APP_KEY', '');
    if (strlen($key) < 32) throw new RuntimeException('APP_KEY belum diatur (minimal 32 karakter).');
    return $key;
}
function redirectTo(string $url): never { header('Location: ' . $url, true, 302); exit; }
function html(string $value): string { return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function failPage(string $message, int $status = 400): never {
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Login Hotspot</title><body style="font:16px system-ui;background:#101827;color:#fff;display:grid;place-items:center;min-height:90vh"><main style="max-width:520px;padding:28px;background:#1d293b;border-radius:18px"><h2>Login Google belum berhasil</h2><p>' . html($message) . '</p><p>Silakan kembali ke halaman WiFi RIABUSANA atau hubungi administrator.</p></main></body></html>';
    exit;
}
loadEnvFile(dirname(__DIR__) . '/.env');
$secure = filter_var(envv('SESSION_SECURE', 'true'), FILTER_VALIDATE_BOOLEAN);
session_name('RIABUSANA_GOOGLE');
session_set_cookie_params(['lifetime'=>0, 'path'=>'/', 'secure'=>$secure, 'httponly'=>true, 'samesite'=>'Lax']);
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
