<?php
declare(strict_types=1);

function db(): PDO {
    $dir = dirname(__DIR__) . '/storage';
    if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) throw new RuntimeException('Tidak dapat membuat direktori storage.');
    $pdo = new PDO('sqlite:' . $dir . '/riabusana_google.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $pdo->exec('PRAGMA journal_mode=WAL');
    $pdo->exec('PRAGMA busy_timeout=5000');
    $pdo->exec("CREATE TABLE IF NOT EXISTS google_links (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        hotspot_username TEXT NOT NULL UNIQUE,
        google_sub TEXT NOT NULL UNIQUE,
        google_email TEXT NOT NULL,
        google_name TEXT NOT NULL DEFAULT '',
        status TEXT NOT NULL DEFAULT 'active' CHECK(status IN ('active','revoked')),
        linked_at INTEGER NOT NULL,
        updated_at INTEGER NOT NULL
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS reset_audit (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        hotspot_username TEXT NOT NULL,
        google_sub_hash TEXT NOT NULL,
        ip_hash TEXT NOT NULL,
        result TEXT NOT NULL,
        created_at INTEGER NOT NULL
    )");
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_reset_audit_time ON reset_audit(created_at)');
    $pdo->exec("CREATE TABLE IF NOT EXISTS rate_limits (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        subject_hash TEXT NOT NULL,
        action TEXT NOT NULL,
        created_at INTEGER NOT NULL
    )");
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_rate_limits_lookup ON rate_limits(subject_hash, action, created_at)');
    return $pdo;
}

function clientIpHash(): string {
    return hash_hmac('sha256', (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'), appKey());
}

function enforceRateLimit(string $subject, string $action, int $limit, int $windowSeconds): void {
    $pdo = db();
    $now = time();
    $hash = hash_hmac('sha256', strtolower(trim($subject)), appKey());
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM rate_limits WHERE subject_hash=? AND action=? AND created_at>?');
    $stmt->execute([$hash, $action, $now - $windowSeconds]);
    if ((int)$stmt->fetchColumn() >= $limit) throw new RuntimeException('Terlalu banyak percobaan. Silakan coba kembali beberapa saat lagi.');
    $insert = $pdo->prepare('INSERT INTO rate_limits(subject_hash, action, created_at) VALUES(?,?,?)');
    $insert->execute([$hash, $action, $now]);
    $pdo->exec('DELETE FROM rate_limits WHERE created_at < ' . ($now - 86400));
}

function auditReset(string $username, string $googleSub, string $result): void {
    $stmt = db()->prepare('INSERT INTO reset_audit(hotspot_username, google_sub_hash, ip_hash, result, created_at) VALUES(?,?,?,?,?)');
    $stmt->execute([$username, hash_hmac('sha256', $googleSub, appKey()), clientIpHash(), $result, time()]);
}

function renderPage(string $title, string $body): never {
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>' . html($title) . ' - RIABUSANA HOTSPOT</title><style>
    *{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:20px;font:15px system-ui;background:linear-gradient(135deg,#e7f8fc,#d8edf7);color:#183b4c}.card{width:min(100%,440px);background:#fff;border-radius:22px;padding:28px;box-shadow:0 18px 55px #17465c22}.brand{text-align:center;color:#176b89;font-weight:800;letter-spacing:.08em;font-size:13px}.card h1{text-align:center;font-size:23px;margin:12px 0 8px}.muted{color:#66808c;text-align:center;line-height:1.55}.field{margin:18px 0}.field label{display:block;font-size:13px;font-weight:700;margin-bottom:7px}.field input{width:100%;border:1px solid #cbdde4;border-radius:12px;padding:13px;font:inherit;outline-color:#1684a8}.btn{display:block;width:100%;border:0;border-radius:12px;padding:14px;background:#147da0;color:white;font-weight:700;font-size:15px;cursor:pointer}.link{display:block;text-align:center;margin-top:18px;color:#147da0;text-decoration:none}.notice{padding:13px;border-radius:12px;background:#eff8fb;color:#31596a;line-height:1.5}
    </style></head><body><main class="card"><div class="brand">RIA BUSANA · EMPLOYEE NETWORK</div>' . $body . '</main></body></html>';
    exit;
}

function csrfToken(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return (string)$_SESSION['csrf'];
}
function verifyCsrf(): void {
    $given = (string)($_POST['csrf'] ?? '');
    if ($given === '' || empty($_SESSION['csrf']) || !hash_equals((string)$_SESSION['csrf'], $given)) throw new RuntimeException('Sesi formulir tidak valid. Muat ulang halaman dan coba lagi.');
}

function routerFindHotspotUser(string $username): array {
    $client = routerClient();
    $rows = $client->query((new RouterOS\Query('/ip/hotspot/user/print'))->where('name', $username))->read();
    if (!is_array($rows) || count($rows) !== 1 || empty($rows[0]['.id'])) throw new RuntimeException('Akun Hotspot tidak ditemukan atau tidak unik.');
    return [$client, $rows[0]];
}

function routerVerifyActiveSession(string $username, string $mac): bool {
    if ($username === '' || !preg_match('/^[0-9A-Fa-f:]{17}$/', $mac)) return false;
    $client = routerClient();
    $rows = $client->query((new RouterOS\Query('/ip/hotspot/active/print'))->where('user', $username))->read();
    foreach ((array)$rows as $row) {
        if (strtolower((string)($row['mac-address'] ?? '')) === strtolower($mac)) return true;
    }
    return false;
}

function routerUpdateHotspotPassword(string $username, string $newPassword): void {
    if ($username === '' || strlen($username) > 64) {
        throw new RuntimeException('Username Hotspot tidak valid.');
    }
    if ($newPassword === '' || strlen($newPassword) > 128) {
        throw new RuntimeException('Password baru tidak valid.');
    }

    [$client, $user] = routerFindHotspotUser($username);

    // Change the password first. RouterOS API errors must stop the operation.
    $client->query(
        (new RouterOS\Query('/ip/hotspot/user/set'))
            ->equal('.id', $user['.id'])
            ->equal('password', $newPassword)
    )->read();

    // Remove every active session belonging to this Hotspot username.
    $active = $client->query(
        (new RouterOS\Query('/ip/hotspot/active/print'))->where('user', $username)
    )->read();

    foreach ((array)$active as $session) {
        if (!empty($session['.id'])) {
            $client->query(
                (new RouterOS\Query('/ip/hotspot/active/remove'))
                    ->equal('.id', $session['.id'])
            )->read();
        }
    }

    // Verify that no active session remains before reporting success.
    $remaining = $client->query(
        (new RouterOS\Query('/ip/hotspot/active/print'))->where('user', $username)
    )->read();

    if (!empty($remaining)) {
        throw new RuntimeException(
            'Password telah dikirim ke MikroTik, tetapi masih ada sesi Hotspot aktif. Verifikasi pemutusan sesi gagal.'
        );
    }
}
