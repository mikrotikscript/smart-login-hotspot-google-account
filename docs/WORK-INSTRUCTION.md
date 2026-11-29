# WORK INSTRUCTION (WI)
# RIABUSANA HOTSPOT — SMART LOGIN & GOOGLE ACCOUNT RECOVERY

| Informasi | Detail |
|---|---|
| Nomor Dokumen | WI-IT-RH-001 |
| Revisi | 00 |
| Status | Draft Implementasi |
| Tanggal | 30 November 2026 |
| Proyek | Smart Login HOTSPOT & Google Account |
| Repository | https://github.com/mikrotikscript/smart-login-hotspot-google-account |

## 1. Tujuan

Dokumen ini mencatat kondisi aktual, konfigurasi, pekerjaan yang telah dilakukan, serta tahapan lanjutan pengembangan sistem Smart Login Hotspot dan Google Account Recovery untuk RIABUSANA HOTSPOT.

Sistem ditujukan untuk menyediakan halaman login hotspot modern, menghubungkan akun Gmail dengan akun hotspot karyawan yang sudah ada, serta memfasilitasi pemulihan kata sandi melalui Gmail yang telah ditautkan.

## 2. Ruang Lingkup Fitur

1. Halaman captive portal RIABUSANA HOTSPOT.
2. Integrasi Google OAuth.
3. Penautan Gmail ke akun hotspot karyawan menggunakan NIK/username.
4. Pemulihan kata sandi melalui Gmail yang sudah ditautkan.
5. Sinkronisasi kata sandi baru ke MikroTik Hotspot.
6. Pemutusan sesi hotspot lama setelah perubahan kata sandi.
7. Dashboard admin untuk memantau status penautan Gmail dan riwayat pemulihan.

## 3. Infrastruktur dan Lingkungan

| Komponen | Kondisi / Konfigurasi |
|---|---|
| Server aplikasi | Ubuntu LXC |
| Hostname | server-log-vpn-rim |
| IP server | 192.168.5.40 |
| Web server | Nginx 1.24.0 |
| PHP | PHP 8.3 / PHP-FPM 8.3 |
| Composer | 2.7.1 |
| Google SDK | google/apiclient 2.20.1 |
| Database | SQLite melalui PDO |
| Router MikroTik | 192.168.5.250 |
| Port API MikroTik | 17778 |
| API SSL | Nonaktif sesuai konfigurasi yang diuji |
| Hotspot gateway | 172.16.0.1/22 |
| Domain aplikasi | login.riaindahmandiri.com |
| Portal aktif pada profile MikroTik | rb_guest_fix_pass |

## 4. Lokasi Source dan Database

Direktori aplikasi:

```text
/opt/riabusana-google-hotspot/riabusana_php_build/
```

Backend:

```text
/opt/riabusana-google-hotspot/riabusana_php_build/google-hotspot-backend/
```

Document root backend:

```text
/opt/riabusana-google-hotspot/riabusana_php_build/google-hotspot-backend/public
```

Source portal:

```text
/opt/riabusana-google-hotspot/riabusana_php_build/rb_guest/
```

Database SQLite:

```text
google-hotspot-backend/storage/riabusana_google.sqlite
```

Backup source yang sudah dibuat:

```text
/opt/riabusana-google-hotspot/riabusana_php_build.backup-20261128/
```

**Catatan:** Pertahankan direktori backup tersebut. Jangan menghapus atau menimpanya saat proses pengembangan.

## 5. Pekerjaan yang Sudah Dilakukan

### 5.1 Persiapan server dan PHP

- Nginx 1.24.0 aktif.
- PHP 8.3 dan PHP-FPM 8.3 aktif.
- Composer 2.7.1 tersedia.
- Google API Client `google/apiclient` versi 2.20.1 telah terpasang.
- SQLite tersedia melalui PDO.

### 5.2 Konfigurasi web server

Virtual host Nginx:

```text
/etc/nginx/sites-available/riabusana-google-hotspot
```

Nginx telah dikonfigurasi untuk HTTP dan HTTPS lokal. Sertifikat yang digunakan untuk pengujian lokal adalah self-signed:

```text
/etc/nginx/ssl/riabusana/login.crt
/etc/nginx/ssl/riabusana/login.key
```

Health endpoint berhasil diuji secara lokal dan mengembalikan status HTTP 200:

```text
GET /health
{"status":"ok","service":"RIABUSANA Google Hotspot Login"}
```

**Batasan:** HTTPS lokal menggunakan sertifikat self-signed hanya membuktikan layanan lokal dapat berjalan melalui TLS. Sertifikat tersebut bukan sertifikat publik tepercaya untuk menyelesaikan callback Google OAuth di internet.

### 5.3 Koneksi MikroTik API

Koneksi API dari server aplikasi ke MikroTik telah diuji dan berhasil.

Hasil pengujian yang tercatat:

- Status: CONNECTED.
- Identity: MKT-HA1_HA_B_ACTIVE.
- Hotspot server terdeteksi: 1.
- Host API: 192.168.5.250.
- Port API: 17778.

### 5.4 Database

Database SQLite telah disiapkan. Tabel yang teridentifikasi meliputi:

- `google_links`
- `reset_audit`
- `rate_limits`

Tabel `google_links` menyimpan relasi akun hotspot dengan identitas Google, termasuk username hotspot, Google subject, email, nama, status, dan waktu penautan.

Pada pemeriksaan terakhir, belum ada akun Gmail yang berhasil ditautkan: jumlah record `google_links` adalah 0.

## 6. Kondisi Implementasi Saat Dokumen Dibuat

| Item | Status aktual |
|---|---|
| Persiapan PHP, Composer, PHP-FPM | Selesai |
| Instalasi Google API Client | Selesai |
| Nginx HTTP | Selesai |
| HTTPS lokal self-signed | Selesai untuk pengujian lokal |
| Health endpoint | Berhasil diuji |
| Koneksi MikroTik API | Berhasil diuji |
| Skema database SQLite | Sudah tersedia |
| Halaman pemulihan lokal | Sudah dapat ditampilkan |
| Penautan Gmail ke akun hotspot | Belum berhasil diuji sampai tersimpan |
| Data Gmail pada `google_links` | Belum ada |
| Sinkronisasi source portal ke folder aktif MikroTik | Belum dilakukan / belum diverifikasi |
| Pengujian pemulihan end-to-end | Belum selesai |
| Uji perubahan password pada MikroTik end-to-end | Belum selesai |
| Dashboard admin | Belum dikembangkan |

Status di atas merupakan kondisi pada saat WI dibuat, bukan pernyataan bahwa seluruh fitur sudah berfungsi di produksi.

## 7. Rute Aplikasi yang Teridentifikasi

Rute backend yang tersedia pada source saat pemeriksaan:

| Method | Route | Fungsi |
|---|---|---|
| GET | `/health` | Pemeriksaan kesehatan layanan |
| GET | `/hotspot/google/start` | Memulai alur Google OAuth |
| GET | `/hotspot/google/link` | Halaman/alur penautan Gmail |
| POST | `/hotspot/google/link/start` | Memulai penautan dengan pemeriksaan CSRF dan sesi |
| GET | `/hotspot/forgot` | Halaman pemulihan |
| POST | `/hotspot/forgot/start` | Memulai permintaan pemulihan |
| GET | `/hotspot/google/callback` | Callback Google OAuth |
| POST | `/hotspot/reset` | Proses reset password |

Ketersediaan route pada source tidak berarti seluruh alur sudah tervalidasi end-to-end.

## 8. Tahapan Pekerjaan Lanjutan

### Tahap 1 — Portal MikroTik

1. Periksa file portal yang sedang digunakan oleh profile aktif `default` dan `hsprof1`.
2. Profile yang diperiksa saat ini menunjuk ke direktori `rb_guest_fix_pass`.
3. Bandingkan source portal `rb_guest` dengan portal aktif.
4. Buat backup portal aktif sebelum perubahan.
5. Sinkronkan hasil revisi secara terkontrol dan uji dari jaringan hotspot.

Jangan mengganti direktori portal aktif sebelum proses backup dan pemeriksaan selesai.

### Tahap 2 — Gmail Linking

1. Pastikan identitas pengguna hotspot yang sedang login dapat diverifikasi.
2. Validasi NIK/username terhadap akun hotspot yang sudah ada.
3. Jalankan Google OAuth dengan callback yang dapat dijangkau Google melalui HTTPS tepercaya.
4. Simpan relasi Google account dan hotspot username pada `google_links`.
5. Verifikasi bahwa satu Gmail hanya ditautkan sesuai aturan yang ditetapkan.
6. Uji logout, login ulang, dan pembukaan halaman recovery.

### Tahap 3 — Google Account Recovery

1. Pengguna memasukkan NIK/username.
2. Sistem memeriksa apakah akun memiliki Gmail tertaut.
3. Sistem memulai verifikasi melalui Gmail tersebut.
4. Sistem memberikan akses reset yang terbatas dan memiliki masa berlaku.
5. Password baru diproses melalui backend.
6. Backend memperbarui password akun Hotspot di MikroTik.
7. Sesi aktif lama diputus bila proses update berhasil.
8. Catat aktivitas pada tabel audit.
9. Uji skenario berhasil, gagal, kedaluwarsa, dan pembatasan percobaan.

### Tahap 4 — Dashboard Admin

Dashboard direncanakan untuk menampilkan:

- Daftar akun hotspot.
- Status Gmail tertaut atau belum tertaut.
- Informasi waktu penautan.
- Riwayat permintaan pemulihan.
- Status keberhasilan atau kegagalan proses.
- Log aktivitas admin.

## 9. Keamanan dan Pengelolaan Rahasia

1. Jangan pernah mengunggah file `.env`, kredensial MikroTik, Google Client Secret, APP_KEY, private key, atau database produksi yang memuat data pribadi ke repository.
2. Sediakan `.env.example` hanya berisi nama variabel dan nilai contoh yang tidak rahasia.
3. Jangan mengganti APP_KEY pada instalasi yang sudah berjalan tanpa rencana migrasi yang tervalidasi.
4. Terapkan CSRF protection pada operasi yang mengubah data.
5. Terapkan rate limiting pada alur pemulihan.
6. Batasi masa berlaku token atau grant pemulihan.
7. Catat aktivitas penting tanpa menyimpan password atau OAuth authorization code.
8. Gunakan HTTPS publik dengan sertifikat tepercaya untuk callback Google OAuth.
9. Batasi hak akses API MikroTik sesuai kebutuhan aplikasi.
10. Lakukan backup database dan konfigurasi sebelum perubahan produksi.

## 10. Kriteria Penerimaan

Implementasi dinyatakan siap setelah seluruh pengujian berikut berhasil:

- Portal tampil dengan benar dari jaringan hotspot.
- Pengguna dapat login menggunakan akun hotspot yang berlaku.
- Pengguna dapat menautkan Gmail ke akun hotspot miliknya.
- Data penautan tersimpan dan dapat diverifikasi.
- Pengguna dapat memulai pemulihan dengan Gmail yang sudah tertaut.
- Gmail yang belum tertaut tidak dapat digunakan untuk mengambil alih akun.
- Password baru berhasil disinkronkan ke MikroTik.
- Sesi lama diputus setelah perubahan password berhasil.
- Riwayat pemulihan tercatat.
- Dashboard admin menampilkan status dan riwayat yang benar.

## 11. Riwayat Revisi

| Revisi | Tanggal | Keterangan |
|---|---|---|
| 00 | 30 November 2026 | Dokumen awal berdasarkan hasil pekerjaan dan pengujian yang telah dilakukan |

## 12. Persetujuan

| Disiapkan oleh | Diperiksa oleh | Disetujui oleh |
|---|---|---|
| Tim IT / Implementasi | __________________ | __________________ |
| Tanggal: __________ | Tanggal: __________ | Tanggal: __________ |

---

Dokumen ini adalah catatan implementasi awal. Perbarui status dan riwayat revisi setiap kali ada perubahan konfigurasi, source code, atau hasil pengujian.
