# RIABUSANA Gmail Password Recovery (PHP)

Fitur ini menambahkan pemetaan Gmail-ke-username Hotspot dan pemulihan password melalui Google OAuth. Tidak menggunakan WhatsApp.

## Alur pengaitan Gmail (self-service yang dibuktikan sesi Hotspot)
1. Karyawan login normal menggunakan NIK/password.
2. Dari `status.html`, klik **Hubungkan Gmail untuk Recovery**.
3. Backend memeriksa sesi aktif di MikroTik berdasarkan username + MAC (data aktif router, bukan hanya parameter browser).
4. Karyawan menyelesaikan Google OAuth. Google `sub` disimpan sebagai identitas utama.
5. Satu username Hotspot hanya dapat memiliki satu Google ID aktif; satu Google ID hanya dapat dimiliki satu username.

## Alur lupa password
1. Buka `https://login.riaindahmandiri.com/hotspot/forgot`.
2. Masukkan NIK/username.
3. Selesaikan Google OAuth.
4. Backend mencocokkan Google `sub` dengan mapping yang sudah dibuat sebelumnya.
5. Jika cocok, karyawan dapat mengubah password. Backend memperbarui `/ip/hotspot/user` dan memutus sesi aktif username tersebut.

## Database
SQLite disimpan di `storage/riabusana_google.sqlite` (di luar document root). Tabel: `google_links`, `reset_audit`, `rate_limits`. Tidak menyimpan password Hotspot, access token Google, atau OTP. Google ID dan IP di audit disimpan dalam bentuk HMAC.

## Persyaratan tambahan
Pasang ekstensi SQLite PHP (Ubuntu 24.04 + PHP 8.3):

```bash
apt install -y php8.3-sqlite3
systemctl restart php8.3-fpm
```

Pastikan document root Nginx tetap hanya ke folder `public/`. Beri PHP-FPM hak tulis hanya pada `storage/`:

```bash
chown -R root:www-data /opt/riabusana-google-hotspot/riabusana_php_build/google-hotspot-backend
chmod 750 /opt/riabusana-google-hotspot/riabusana_php_build/google-hotspot-backend/storage
chown www-data:www-data /opt/riabusana-google-hotspot/riabusana_php_build/google-hotspot-backend/storage
```

Tambahkan walled-garden untuk domain backend dan endpoint Google OAuth agar captive client dapat mengakses proses login/reset.

## Penting sebelum produksi
- `GOOGLE_REDIRECT_URI` harus persis `https://login.riaindahmandiri.com/hotspot/google/callback` dan didaftarkan di Google Cloud Console.
- DNS domain dan HTTPS harus valid. Saat pengecekan terakhir pada percakapan, DNS publik sempat memberikan NXDOMAIN; jangan aktifkan fitur sebelum DNS stabil.
- RouterOS API hanya boleh diakses dari IP server melalui LAN/VPN, bukan dibuka ke internet.
- Akun API MikroTik harus memiliki policy minimum `read,write,api` dan dibatasi firewall.
- Uji pada satu akun karyawan uji terlebih dahulu. Pastikan `MIKROTIK_HOST`, port, TLS, user, password, dan `HOTSPOT_LOGIN_HOSTS` benar.
- Kebijakan password minimum tidak dipaksakan di halaman reset agar konsisten dengan portal saat ini; tetap gunakan password kuat. Batas maksimum 128 karakter.
- Pengaitan Gmail dilakukan dari status page setelah login normal. Jika router tidak menunjukkan active session dengan username dan MAC yang sama, linking ditolak.
- Login Google captive portal lama tetap dipertahankan dan masih membuat akun Google khusus `g...`; alur itu belum diubah menjadi login ke akun NIK. Jangan anggap kedua mekanisme sudah menyatu sebelum migrasi/login mapping dirancang dan diuji.
- Tidak mengubah layanan reset lama di port 8082. Halaman ubah password biasa masih menunjuk ke layanan tersebut.
