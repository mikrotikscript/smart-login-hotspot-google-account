# Smart Login HOTSPOT & Google Account

Project RIABUSANA HOTSPOT untuk mengembangkan pengalaman login hotspot yang lebih modern serta pengelolaan penautan Gmail dan pemulihan akun.

> **Status: Draft implementasi / in progress.** Dokumen ini menggambarkan status berdasarkan pekerjaan yang sudah dilakukan. Integrasi linking Gmail dan recovery end-to-end belum dinyatakan selesai.

## Tujuan

- Menyediakan captive portal RIABUSANA HOTSPOT yang responsif.
- Menautkan akun Gmail ke akun Hotspot karyawan yang sudah ada.
- Memungkinkan pemulihan password melalui Gmail yang telah ditautkan.
- Menyinkronkan password baru ke MikroTik Hotspot dan mengakhiri sesi lama setelah perubahan berhasil.
- Menyediakan dashboard admin untuk status penautan dan audit pemulihan.

## Dokumentasi

- [Work Instruction (WI)](docs/WORK-INSTRUCTION.md)

## Komponen dan lingkungan yang sudah diuji

| Komponen | Nilai / status |
|---|---|
| Application host | Ubuntu LXC |
| Application IP | 192.168.88.40 |
| Web server | Nginx 1.24.0 |
| PHP | PHP 8.3 / PHP-FPM |
| Google SDK | google/apiclient 2.20.1 |
| Database | SQLite via PDO |
| MikroTik API host | 192.168.88.250 |
| MikroTik API port | 8728 |
| Hotspot gateway | 172.16.0.1/21 |
| Domain konfigurasi | login.riaindahmandiri.com |

Lihat WI untuk detail konfigurasi, folder kerja, rute aplikasi, status pengujian, dan daftar pekerjaan berikutnya.

## Status ringkas

**Sudah dilakukan:** persiapan server dan dependency PHP, konfigurasi Nginx HTTP dan HTTPS lokal untuk pengujian, health endpoint, konektivitas MikroTik API, serta skema awal database SQLite.

**Belum selesai / belum tervalidasi:** penyimpanan relasi Gmail ke akun Hotspot, sinkronisasi portal ke direktori aktif MikroTik, uji pemulihan end-to-end, uji update password end-to-end, dan dashboard admin.

## Struktur repository

```text
.
├── docs/
│   └── WORK-INSTRUCTION.md
├── .env.example
├── .gitignore
├── README.md
└── SECURITY.md
```

Source aplikasi akan ditambahkan setelah source aktual ditinjau dan dipastikan tidak membawa rahasia, database produksi, atau data pribadi.

## Memulai pengembangan

1. Baca [Work Instruction](docs/WORK-INSTRUCTION.md).
2. Salin `.env.example` menjadi `.env` pada lingkungan lokal.
3. Isi variabel lokal menggunakan secret milik lingkungan masing-masing.
4. Jangan commit file `.env`, key, sertifikat privat, atau database produksi.

Saat ini repository berisi dokumentasi dan template awal; belum merupakan paket instalasi aplikasi siap deploy.

## Keamanan

- Jangan commit `.env`, OAuth client secret, APP_KEY, password, token, atau kredensial MikroTik.
- Jangan commit file database produksi atau backup yang memuat data pribadi.
- Gunakan HTTPS publik dengan sertifikat tepercaya untuk callback Google OAuth.
- Pertahankan APP_KEY yang sudah berjalan; rotasi memerlukan rencana migrasi.
- Ikuti [SECURITY.md](SECURITY.md) untuk pelaporan kerentanan.

## Repository

https://github.com/mikrotikscript/smart-login-hotspot-google-account
