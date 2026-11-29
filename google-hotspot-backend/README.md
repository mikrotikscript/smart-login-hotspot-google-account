# RIABUSANA HOTSPOT — Google Login (PHP)

Paket integrasi PHP untuk portal `rb_guest` HTML5 Animated v5. Backend memakai Google OAuth 2.0 / OpenID Connect modern (bukan Google+ API yang sudah dihentikan) dan RouterOS API untuk membuat/memperbarui akun Hotspot.

## Struktur
- `rb_guest/` — portal MikroTik asli dari ZIP pengguna; tombol Google diarahkan ke backend.
- `google-hotspot-backend/gpconfig.php` — konfigurasi kompatibilitas, kredensial dibaca dari `.env`.
- `google-hotspot-backend/google.php` — compatibility entry point.
- `google-hotspot-backend/routeros_api.class.php` — compatibility shim; library RouterOS modern diinstal via Composer.
- `google-hotspot-backend/public/index.php` — route OAuth start/callback.

## Persiapan server Ubuntu

```bash
sudo apt update
sudo apt install -y nginx php-fpm php-cli php-curl php-mbstring php-xml php-zip php-bcmath php-sockets unzip curl
# Install Composer sesuai dokumentasi resmi Composer bila belum tersedia
cd /var/www/riabusana-google-hotspot/google-hotspot-backend
composer install --no-dev --optimize-autoloader
cp .env.example .env
nano .env
chmod 640 .env
```

Buat APP_KEY dengan:
```bash
openssl rand -hex 32
```

Masukkan hasilnya ke `APP_KEY`. Isi Google Client ID/Secret, URL callback, IP/port API MikroTik, user API khusus, profil hotspot, dan host login hotspot. Jangan gunakan user `admin` MikroTik.

## Google Cloud Console
1. Buat project dan OAuth Client ID tipe **Web application**.
2. Authorized redirect URI harus sama persis dengan `GOOGLE_REDIRECT_URI`, contoh `https://login.riaindahmandiri.com/hotspot/google/callback`.
3. Aktifkan consent screen dan scope `openid`, `email`, `profile`.
4. Google+ API tidak diperlukan.

## Nginx
Arahkan document root ke folder `google-hotspot-backend/public`. Contoh server block (sesuaikan sertifikat SSL dan versi PHP-FPM):

```nginx
server {
    listen 443 ssl http2;
    server_name login.riaindahmandiri.com;
    root /var/www/riabusana-google-hotspot/google-hotspot-backend/public;
    index index.php;
    location / { try_files $uri $uri/ /index.php?$query_string; }
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php-fpm.sock; # sesuaikan socket versi PHP Ubuntu
    }
    location ~ /\. { deny all; }
}
```

## RouterOS
- Aktifkan API-SSL (8729) dan batasi firewall agar hanya IP server Ubuntu/VPN yang boleh mengaksesnya.
- Buat user API terpisah dengan policy minimum `read,write,api` dan batasi sumbernya melalui firewall.
- Pastikan `MIKROTIK_HOST` dapat dijangkau server melalui LAN/VPN.
- Pastikan profil hotspot pada `.env` benar.
- Tambahkan domain backend dan endpoint Google OAuth yang diperlukan ke Walled Garden. Minimal domain portal `login.riaindahmandiri.com`, `accounts.google.com`, `oauth2.googleapis.com`, `www.googleapis.com`, dan aset Google yang diperlukan.

## Catatan penting sebelum produksi
- `HOTSPOT_LOGIN_HOSTS` harus berisi host/IP yang muncul pada `$(link-login-only)` dari halaman hotspot. Jika memakai nama DNS, pastikan perangkat klien bisa resolve nama tersebut sebelum login.
- Portal mengirim parameter `login_url`, `chap_id`, `chap_challenge`, `dst`, dan `mac` ke backend. Backend memvalidasi host login terhadap allowlist untuk mencegah open redirect.
- Batas `shared-users=3` diterapkan pada akun hotspot yang dibuat. Ini membatasi sesi bersamaan per akun Google, bukan membatasi total perangkat yang pernah dipakai.
- Password akun hotspot diturunkan secara deterministik dari Google `sub` dan `APP_KEY`. Jaga `APP_KEY` tetap rahasia dan jangan menggantinya setelah akun dibuat, kecuali siap mereset akun-akun Google.
- Tidak ada email/password Google yang disimpan. Hanya klaim identitas dari Google yang dipakai.
- Paket belum dapat diuji terhadap router nyata karena alamat API, kredensial, profile hotspot, domain/certificate, dan konfigurasi walled garden milik instalasi belum diberikan.

## Pemeriksaan awal
```bash
php -l public/index.php
php -l src/bootstrap.php
php -l src/routeros.php
curl -I https://login.riaindahmandiri.com/health
```

Jangan menyalin `.env` ke folder publik atau mengunggahnya ke GitHub.
