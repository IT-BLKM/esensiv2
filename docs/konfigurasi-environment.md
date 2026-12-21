# Referensi Konfigurasi Environment

> Sumber templat: `.env.example`. Semua nilai di bawah adalah **default aplikasi**
> bila variabel tidak diisi. Jangan pernah menaruh nilai rahasia di dokumen ini;
> isi `.env` di server masing-masing.

---

## 1. Aplikasi

| Variabel | Default | Keterangan |
|---|---|---|
| `APP_NAME` | `Esensi` | Nama aplikasi (dipakai di judul & email) |
| `APP_ENV` | `local` | `production` di server produksi |
| `APP_KEY` | — | **Wajib**; buat dengan `php artisan key:generate` |
| `APP_DEBUG` | `true` | **Wajib `false` di produksi** (jangan bocorkan stack trace) |
| `APP_URL` | `http://localhost:8000` | URL publik, dipakai untuk link absolut |
| `APP_LOCALE` | `en` | Bahasa aplikasi bawaan |
| `APP_FALLBACK_LOCALE` | `en` | Cadangan bila terjemahan tidak ada |
| `APP_FAKER_LOCALE` | `en_US` | Lokale Faker untuk seeder/test |
| `APP_MAINTENANCE_DRIVER` | `file` | Penyimpanan status maintenance |

---

## 2. Hash & password

| Variabel | Default | Keterangan |
|---|---|---|
| `HASH_DRIVER` | `argon2id_bcrypt` | Argon2id untuk hash baru; tetap bisa verifikasi bcrypt lama |
| `BCRYPT_ROUNDS` | `12` | Hanya untuk verifikasi hash lama |
| `ARGON_MEMORY` | `65536` | KiB per verifikasi (64 MiB). Turunkan bila RAM server terbatas |
| `ARGON_TIME` | `4` | Iterasi Argon2id |
| `ARGON_THREADS` | `1` | Thread Argon2id |
| `HASH_REHASH_ON_LOGIN` | `true` | Bcrypt lama otomatis diganti Argon2id saat login berhasil |
| `PEGAWAI_DEFAULT_PASSWORD` | `123456` | Password awal akun pegawai saat ETL/go-live. **Jangan dipakai ulang setelah pegawai mengganti password** |

> Di test, `phpunit.xml` menurunkan parameter hash agar cepat. Jangan mengubah
> nilai di `.env` hanya untuk test.

---

## 3. Database

| Variabel | Default | Keterangan |
|---|---|---|
| `DB_CONNECTION` | `sqlite` | `mysql` atau `mariadb` untuk produksi; `sqlite` untuk mulai cepat |
| `DB_HOST` | `127.0.0.1` | Host database |
| `DB_PORT` | `3306` | Port database |
| `DB_DATABASE` | `laravel` | Nama database |
| `DB_USERNAME` | `root` | User database |
| `DB_PASSWORD` | — | Password database |

Produksi memakai MariaDB 11. Test lokal memakai SQLite `:memory:`; CI memakai
MariaDB (lihat [`testing.md`](testing.md)).

---

## 4. Session, cache, queue, storage, mail

| Variabel | Default | Keterangan |
|---|---|---|
| `SESSION_DRIVER` | `database` | Session disimpan di tabel `sessions` |
| `SESSION_LIFETIME` | `120` | Menit sebelum session kedaluwarsa |
| `SESSION_ENCRYPT` | `false` | Enkripsi isi session |
| `SESSION_PATH` | `/` | Path cookie |
| `SESSION_DOMAIN` | `null` | **Biarkan `null`** agar cookie tidak bocor antar-subdomain |
| `SESSION_SECURE_COOKIE` | `false` | **Wajib `true` di produksi HTTPS** |
| `CACHE_STORE` | `database` | Penyimpanan cache |
| `CACHE_PREFIX` | — | Prefix key cache (berguna bila satu DB dipakai beberapa app) |
| `QUEUE_CONNECTION` | `database` | Antrean job; saat ini belum ada job queued |
| `FILESYSTEM_DISK` | `local` | Disk default; foto absen ada di disk privat `local` |
| `BROADCAST_CONNECTION` | `log` | Tidak dipakai untuk broadcast nyata |
| `MAIL_MAILER` | `log` | Surat ditulis ke log; **aplikasi tidak memakai SMTP** |
| `MAIL_FROM_ADDRESS` | `hello@example.com` | Alamat pengirim bila email dipakai |
| `MAIL_FROM_NAME` | `${APP_NAME}` | Nama pengirim |

Opsional: `MEMCACHED_HOST`, `REDIS_*` bila nanti memakai Memcached/Redis.

---

## 5. Presensi

| Variabel | Default | Keterangan |
|---|---|---|
| `PRESENSI_LAT` | `-2.91380858459444` | Lintang kantor (derajat desimal, minus = selatan) |
| `PRESENSI_LONG` | `104.69505610526285` | Bujur kantor (derajat desimal, timur positif) |
| `PRESENSI_RADIUS` | `25000` | Radius absen dalam **meter**. Default dev sengaja longgar (25 km) |
| `PRESENSI_KODE_JAM_KERJA_DIABAIKAN` | `JK03` | Kode shift yang tidak dihitung terlambat, pisahkan dengan koma |
| `PRESENSI_ZONA_WAKTU` | `Asia/Jakarta` | Zona waktu penilaian tanggal absensi |
| `PRESENSI_BATAS_AKHIR_PULANG` | *(kosong)* | Jam terakhir absen pulang (HH:MM) sebelum dinilai PSW4; kosong = target pulang + 60 menit. Dapat diubah admin di menu Konfigurasi |
| `PRESENSI_NAMA_KANTOR` | `Balai Laboratorium Kesehatan Masyarakat Palembang` | Header laporan |
| `PRESENSI_ALAMAT_KANTOR` | `Jl. SMB II No. 55, ...` | Header laporan |
| `PRESENSI_KOREKSI_MENIT` | `20` | Lama (menit) area koreksi presensi admin tetap terbuka setelah password |

**Penting:** lokasi kantor sekarang dikelola sebagai daftar di menu Konfigurasi
(tabel `lokasi_kantor`). Nilai `PRESENSI_LAT`/`LONG`/`RADIUS` hanya dipakai sebagai
awal/fallback bila daftar kosong. Isi koordinat dan radius kantor yang sebenarnya
sebelum produksi.

---

## 6. Log aktivitas

| Variabel | Default | Keterangan |
|---|---|---|
| `LOG_SIMPAN_HARI` | `365` | Lama log aktivitas disimpan (hari); `0` = selamanya. Pembersihan dijadwalkan harian 00:30 WIB lewat `log:bersihkan` |

Log mencatat akun, waktu (WIB di tampilan), perangkat, IP, dan aksi pengguna.
Password, token, dan isi berkas tidak pernah disimpan.

---

## 7. Frontend (Vite)

| Variabel | Default | Keterangan |
|---|---|---|
| `VITE_APP_NAME` | `${APP_NAME}` | Nama aplikasi yang diekspos ke asset |

---

## 8. Checklist konfigurasi produksi

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://esensi.domain-anda.go.id

DB_CONNECTION=mysql
DB_HOST=...
DB_DATABASE=...
DB_USERNAME=...
DB_PASSWORD=...

SESSION_SECURE_COOKIE=true
SESSION_DOMAIN=null

PRESENSI_LAT=...
PRESENSI_LONG=...
PRESENSI_RADIUS=...
PRESENSI_ZONA_WAKTU=Asia/Jakarta

# Masa simpan log aktivitas (hari); 0 = selamanya.
LOG_SIMPAN_HARI=365
```

Setelah mengubah `.env` di server: `php artisan config:clear` (atau
`php artisan optimize:clear`). Jangan meng-commit `.env`.

Detail deployment & cron: [`panduan-deployment.md`](panduan-deployment.md).
