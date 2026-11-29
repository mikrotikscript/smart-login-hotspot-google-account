<?php
declare(strict_types=1);

use RouterOS\Client;
use RouterOS\Query;

function routerClient(): Client {
    $host = (string)envv('MIKROTIK_HOST', '');
    $user = (string)envv('MIKROTIK_USER', '');
    $pass = (string)envv('MIKROTIK_PASSWORD', '');
    if ($host === '' || $user === '' || $pass === '') throw new RuntimeException('Konfigurasi API MikroTik belum lengkap.');
    return new Client([
        'host'=>$host, 'user'=>$user, 'pass'=>$pass,
        'port'=>(int)envv('MIKROTIK_PORT', '8728'),
        'ssl'=>filter_var(envv('MIKROTIK_SSL', 'false'), FILTER_VALIDATE_BOOLEAN),
        'timeout'=>5, 'socket_timeout'=>10,
    ]);
}

function ensureHotspotUser(string $googleSub, string $displayName): array {
    $client = routerClient();
    // Stable pseudonymous username per Google account. Password is deterministic but secret-keyed.
    $username = 'g' . substr(hash('sha256', $googleSub), 0, 20);
    $password = hash_hmac('sha256', 'riabusana-hotspot:' . $googleSub, appKey());
    $profile = (string)envv('HOTSPOT_PROFILE', 'default');
    $shared = max(1, min(10, (int)envv('HOTSPOT_SHARED_USERS', '3')));
    $comment = 'RIABUSANA Google Login';

    $found = $client->query((new Query('/ip/hotspot/user/print'))->where('name', $username))->read();
    if (is_array($found) && count($found) > 0 && !empty($found[0]['.id'])) {
        $q = (new Query('/ip/hotspot/user/set'))
            ->equal('.id', $found[0]['.id'])
            ->equal('password', $password)
            ->equal('profile', $profile)
            ->equal('shared-users', (string)$shared)
            ->equal('comment', $comment);
        $client->query($q)->read();
    } else {
        $q = (new Query('/ip/hotspot/user/add'))
            ->equal('name', $username)
            ->equal('password', $password)
            ->equal('profile', $profile)
            ->equal('shared-users', (string)$shared)
            ->equal('comment', $comment);
        $client->query($q)->read();
    }
    return ['username'=>$username, 'password'=>$password];
}
