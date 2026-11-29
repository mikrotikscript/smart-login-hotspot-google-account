<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/src/routeros.php';
require_once dirname(__DIR__) . '/src/security.php';

use Google\Client as GoogleClient;

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$config = require dirname(__DIR__) . '/gpconfig.php';

function googleClient(array $config): GoogleClient {
    if (!$config['client_id'] || !$config['client_secret'] || !$config['redirect_uri']) throw new RuntimeException('Google OAuth belum dikonfigurasi di file .env.');
    $g = new GoogleClient();
    $g->setClientId($config['client_id']); $g->setClientSecret($config['client_secret']); $g->setRedirectUri($config['redirect_uri']);
    $g->setScopes(['openid','email','profile']); $g->setAccessType('online'); $g->setPrompt('select_account');
    return $g;
}
function safeHotspotLoginUrl(string $url): string {
    $parts = parse_url($url);
    if (!$parts || !in_array(strtolower($parts['scheme'] ?? ''), ['http','https'], true) || empty($parts['host'])) throw new RuntimeException('Alamat login MikroTik tidak valid.');
    $allowed = array_filter(array_map('trim', explode(',', (string)envv('HOTSPOT_LOGIN_HOSTS', envv('MIKROTIK_HOST', '')))));
    if (!in_array(strtolower($parts['host']), array_map('strtolower', $allowed), true)) throw new RuntimeException('Host login MikroTik tidak masuk daftar HOTSPOT_LOGIN_HOSTS.');
    return $url;
}
function beginGoogle(string $purpose, array $extra = []): never {
    $_SESSION['oauth_state'] = bin2hex(random_bytes(32));
    $_SESSION['oauth_purpose'] = $purpose;
    $_SESSION['oauth_started'] = time();
    foreach ($extra as $key => $value) $_SESSION[$key] = $value;
    $config = require dirname(__DIR__) . '/gpconfig.php';
    $google = googleClient($config); $google->setState($_SESSION['oauth_state']);
    redirectTo($google->createAuthUrl());
}
function getGoogleIdentity(array $config): array {
    if (empty($_GET['code'])) throw new RuntimeException('Google tidak mengembalikan kode autentikasi.');
    $google = googleClient($config); $token = $google->fetchAccessTokenWithAuthCode((string)$_GET['code']);
    if (isset($token['error'])) throw new RuntimeException('Autentikasi Google gagal.');
    $google->setAccessToken($token); $payload = $google->verifyIdToken();
    if (!$payload || empty($payload['sub']) || empty($payload['email']) || empty($payload['email_verified'])) throw new RuntimeException('Akun Google tidak terverifikasi.');
    $allowedDomain = trim((string)envv('GOOGLE_ALLOWED_DOMAIN', ''));
    if ($allowedDomain !== '' && strtolower(substr(strrchr((string)$payload['email'], '@') ?: '', 1)) !== strtolower($allowedDomain)) throw new RuntimeException('Gunakan akun Google dengan domain @' . $allowedDomain . '.');
    return $payload;
}
function showForgotForm(string $message = ''): never {
    $csrf = html(csrfToken());
    $msg = $message !== '' ? '<p class="notice">' . html($message) . '</p>' : '<p class="muted">Masukkan NIK. Kami akan meminta verifikasi melalui akun Google yang sebelumnya sudah ditautkan ke akun Hotspot Anda.</p>';
    renderPage('Lupa Password', '<h1>Lupa Password?</h1>' . $msg . '<form method="post" action="/hotspot/forgot/start"><input type="hidden" name="csrf" value="' . $csrf . '"><div class="field"><label for="nik">NIK / Username Hotspot</label><input id="nik" name="username" autocomplete="username" maxlength="64" required></div><button class="btn" type="submit">Verifikasi dengan Google</button></form><a class="link" href="javascript:history.back()">Kembali</a>');
}

try {
    if ($path === '/health') { header('Content-Type: application/json'); echo json_encode(['status'=>'ok','service'=>'RIABUSANA Google Hotspot Login']); exit; }

    // Existing captive portal Google login flow.
    if ($path === '/hotspot/google/start') {
        $loginUrl = safeHotspotLoginUrl((string)($_GET['login_url'] ?? ''));
        $chapId = (string)($_GET['chap_id'] ?? '');
        $chapChallenge = (string)($_GET['chap_challenge'] ?? '');
        $dst = (string)($_GET['dst'] ?? '');
        $mac = (string)($_GET['mac'] ?? '');
        if (strlen($chapId) > 64 || strlen($chapChallenge) > 128 || strlen($dst) > 2048 || strlen($mac) > 32) throw new RuntimeException('Parameter hotspot tidak valid.');
        $_SESSION['hotspot_context'] = ['login_url'=>$loginUrl,'chap_id'=>$chapId,'chap_challenge'=>$chapChallenge,'dst'=>$dst,'mac'=>$mac,'created'=>time()];
        beginGoogle('login');
    }

    // Show a confirmation page before starting Gmail linking.
    if ($path === '/hotspot/google/link' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $username = trim((string)($_GET['username'] ?? ''));
        $mac = trim((string)($_GET['mac'] ?? ''));

        if ($username === '' || strlen($username) > 64 ||
            !routerVerifyActiveSession($username, $mac)) {
            failPage('Sesi Hotspot tidak dapat diverifikasi. Login terlebih dahulu, lalu tautkan Gmail dari halaman status.');
        }

        $csrf = html(csrfToken());
        $body = '<h1>Hubungkan Gmail</h1>'
            . '<p class="muted">Hubungkan akun Google pribadi Anda untuk membantu pemulihan password Hotspot.</p>'
            . '<form method="post" action="/hotspot/google/link/start">'
            . '<input type="hidden" name="csrf" value="' . $csrf . '">'
            . '<input type="hidden" name="username" value="' . html($username) . '">'
            . '<input type="hidden" name="mac" value="' . html($mac) . '">'
            . '<button class="btn" type="submit">Lanjutkan dengan Google</button>'
            . '</form>'
            . '<a class="link" href="javascript:history.back()">Kembali</a>';

        renderPage('Konfirmasi Gmail', $body);
    }

    // Start OAuth only after a CSRF-protected POST and a fresh MikroTik session check.
    if ($path === '/hotspot/google/link/start' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        verifyCsrf();

        $username = trim((string)($_POST['username'] ?? ''));
        $mac = trim((string)($_POST['mac'] ?? ''));

        if ($username === '' || strlen($username) > 64 ||
            !routerVerifyActiveSession($username, $mac)) {
            failPage('Sesi Hotspot sudah berakhir. Login ulang sebelum menautkan Gmail.');
        }

        beginGoogle('link', ['link_username'=>$username, 'link_mac'=>$mac]);
    }

    if ($path === '/hotspot/forgot' && $_SERVER['REQUEST_METHOD'] === 'GET') showForgotForm();
    if ($path === '/hotspot/forgot/start' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        verifyCsrf();
        $username = trim((string)($_POST['username'] ?? ''));
        if ($username === '' || strlen($username) > 64 || !preg_match('/^[a-zA-Z0-9._@-]+$/', $username)) showForgotForm('Data tidak dapat diproses. Periksa NIK dan coba lagi.');
        enforceRateLimit('ip:' . (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 'forgot-ip', 10, 900);
        enforceRateLimit('user:' . $username, 'forgot-user', 5, 900);
        beginGoogle('reset', ['reset_username'=>$username]);
    }

    if ($path === '/hotspot/google/callback') {
        $state = (string)($_GET['state'] ?? '');
        if ($state === '' || empty($_SESSION['oauth_state']) || !hash_equals((string)$_SESSION['oauth_state'], $state) || time() - (int)($_SESSION['oauth_started'] ?? 0) > 600) failPage('Sesi Google tidak valid atau kedaluwarsa. Silakan ulangi.');
        unset($_SESSION['oauth_state']);
        $purpose = (string)($_SESSION['oauth_purpose'] ?? 'login'); unset($_SESSION['oauth_purpose'], $_SESSION['oauth_started']);
        $identity = getGoogleIdentity($config); $pdo = db(); $now = time();

        if ($purpose === 'link') {
            $username = (string)($_SESSION['link_username'] ?? '');
            $mac = (string)($_SESSION['link_mac'] ?? '');
            unset($_SESSION['link_username'], $_SESSION['link_mac']);

            if ($username === '' || strlen($username) > 64 ||
                !routerVerifyActiveSession($username, $mac)) {
                failPage('Sesi Hotspot sudah berakhir. Login ulang sebelum menautkan Gmail.');
            }

            try {
                $pdo->beginTransaction();

                // A mapping is permanent until an administrator handles a replacement.
                // Both active and revoked records block self-service relinking.
                $check = $pdo->prepare(
                    'SELECT hotspot_username, google_sub
                     FROM google_links
                     WHERE hotspot_username = ? OR google_sub = ?
                     LIMIT 1'
                );
                $check->execute([$username, (string)$identity['sub']]);
                $existing = $check->fetch();

                if ($existing) {
                    $pdo->rollBack();

                    if ((string)$existing['hotspot_username'] === $username) {
                        failPage('NIK ini sudah pernah ditautkan ke Gmail. Untuk mengganti Gmail, silakan hubungi administrator.');
                    }

                    failPage('Akun Google ini sudah pernah digunakan untuk akun Hotspot lain. Hubungi administrator jika memerlukan bantuan.');
                }

                $insert = $pdo->prepare(
                    'INSERT INTO google_links
                     (hotspot_username, google_sub, google_email, google_name, status, linked_at, updated_at)
                     VALUES (?, ?, ?, ?, "active", ?, ?)'
                );
                $insert->execute([
                    $username,
                    (string)$identity['sub'],
                    (string)$identity['email'],
                    (string)($identity['name'] ?? ''),
                    $now,
                    $now
                ]);

                $pdo->commit();
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                error_log('[RIABUSANA Gmail Link] Database conflict: ' . $e->getMessage());
                failPage('Pengaitan Gmail tidak dapat diselesaikan. NIK atau Gmail mungkin sudah pernah digunakan.');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }

            renderPage(
                'Gmail Terhubung',
                '<h1>Gmail berhasil ditautkan</h1><p class="notice">Akun Google ' .
                html((string)$identity['email']) .
                ' sudah terhubung ke akun Hotspot Anda. Gmail ini dapat digunakan untuk pemulihan password.</p><a class="link" href="/hotspot/forgot">Kembali ke portal</a>'
            );
        }

        if ($purpose === 'reset') {
            $username = (string)($_SESSION['reset_username'] ?? ''); unset($_SESSION['reset_username']);
            $stmt = $pdo->prepare('SELECT google_sub,google_email FROM google_links WHERE hotspot_username=? AND status="active"'); $stmt->execute([$username]); $link = $stmt->fetch();
            if (!$link || !hash_equals((string)$link['google_sub'], (string)$identity['sub'])) { auditReset($username, (string)$identity['sub'], 'google_mismatch'); failPage('Verifikasi tidak berhasil. Pastikan menggunakan Gmail yang sudah ditautkan ke NIK tersebut.'); }
            $_SESSION['reset_grant'] = ['username'=>$username,'google_sub'=>(string)$identity['sub'],'expires'=>$now+300];
            $_SESSION['reset_csrf'] = bin2hex(random_bytes(32));
            $csrf = html((string)$_SESSION['reset_csrf']);
            renderPage('Buat Password Baru', '<h1>Buat Password Baru</h1><p class="muted">Identitas Google terverifikasi untuk ' . html((string)$link['google_email']) . '.</p><form method="post" action="/hotspot/reset"><input type="hidden" name="csrf" value="' . $csrf . '"><div class="field"><label>Password baru</label><input type="password" name="password" autocomplete="new-password" maxlength="128" required></div><div class="field"><label>Ulangi password baru</label><input type="password" name="confirm_password" autocomplete="new-password" maxlength="128" required></div><button class="btn" type="submit">Simpan Password Baru</button></form>');
        }

        // Existing Google captive portal login flow retained for backward compatibility.
        $ctx = $_SESSION['hotspot_context'] ?? null; unset($_SESSION['hotspot_context']);
        if (!$ctx || time() - (int)$ctx['created'] > 600) failPage('Sesi hotspot kedaluwarsa. Silakan ulangi login.');
        $credentials = ensureHotspotUser((string)$identity['sub'], (string)($identity['name'] ?? 'Google User'));
        $loginUrl = safeHotspotLoginUrl((string)$ctx['login_url']); $postPassword = $credentials['password'];
        if ($ctx['chap_id'] !== '' && $ctx['chap_challenge'] !== '') $postPassword = md5($ctx['chap_id'] . $credentials['password'] . $ctx['chap_challenge']);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Menghubungkan WiFi...</title><body style="font:16px system-ui;background:#101827;color:#fff;display:grid;place-items:center;min-height:90vh"><main style="text-align:center;padding:28px"><h2>Google berhasil diverifikasi</h2><p>Menghubungkan perangkat ke WiFi RIABUSANA...</p><form id="hotspot-login" method="post" action="' . html($loginUrl) . '"><input type="hidden" name="username" value="' . html($credentials['username']) . '"><input type="hidden" name="password" value="' . html($postPassword) . '"><input type="hidden" name="dst" value="' . html((string)$ctx['dst']) . '"><input type="hidden" name="popup" value="true"><button type="submit">Lanjutkan</button></form><script>document.getElementById("hotspot-login").submit();</script></main></body></html>'; exit;
    }

    if ($path === '/hotspot/reset' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $grant = $_SESSION['reset_grant'] ?? null; $csrf = (string)($_POST['csrf'] ?? '');
        if (!$grant || (int)$grant['expires'] < time() || empty($_SESSION['reset_csrf']) || !hash_equals((string)$_SESSION['reset_csrf'], $csrf)) failPage('Sesi reset password kedaluwarsa. Silakan mulai kembali.');
        $password = (string)($_POST['password'] ?? ''); $confirm = (string)($_POST['confirm_password'] ?? '');
        if ($password === '' || strlen($password) > 128 || !hash_equals($password, $confirm)) failPage('Password tidak boleh kosong, maksimal 128 karakter, dan kedua kolom harus sama.');
        $username = (string)($grant['username'] ?? '');
        $googleSub = (string)($grant['google_sub'] ?? '');

        if ($username === '' || strlen($username) > 64 || $googleSub === '') {
            failPage('Data verifikasi tidak valid. Silakan mulai proses pemulihan kembali.');
        }

        // Recheck the Gmail ownership immediately before changing the MikroTik password.
        $verify = $pdo->prepare(
            'SELECT google_sub
             FROM google_links
             WHERE hotspot_username = ? AND status = "active"
             LIMIT 1'
        );
        $verify->execute([$username]);
        $currentLink = $verify->fetch();

        if (!$currentLink ||
            !hash_equals((string)$currentLink['google_sub'], $googleSub)) {
            auditReset($username, $googleSub, 'mapping_changed');
            unset($_SESSION['reset_grant'], $_SESSION['reset_csrf']);
            failPage('Verifikasi Gmail sudah tidak berlaku. Silakan ulangi pemulihan atau hubungi administrator.');
        }

        enforceRateLimit('reset:' . $username, 'password-reset', 3, 3600);
        routerUpdateHotspotPassword($username, $password);
        auditReset($username, (string)$grant['google_sub'], 'success');
        unset($_SESSION['reset_grant'], $_SESSION['reset_csrf']); session_regenerate_id(true);
        renderPage('Password Berhasil Diubah', '<h1>Password berhasil diperbarui</h1><p class="notice">Password Hotspot untuk NIK ' . html($username) . ' sudah diubah. Semua sesi Hotspot lama telah diputus. Silakan login kembali menggunakan password baru.</p><a class="link" href="/hotspot/forgot">Kembali</a>');
    }

    failPage('Halaman tidak ditemukan.', 404);
} catch (Throwable $e) {
    error_log('[RIABUSANA Google Recovery] ' . $e->getMessage());
    failPage('Permintaan belum dapat diproses. Silakan coba kembali atau hubungi administrator.', 500);
}
