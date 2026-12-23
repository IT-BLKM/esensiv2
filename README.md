<p align="center">
  <img src="public/images/logo-esensi.jpg" alt="Logo Esensi" width="150">
</p>

<h1 align="center">esensiv2</h1>

<p align="center">
  Sistem presensi pegawai berbasis <strong>GPS + foto + deteksi wajah</strong>, pengajuan cuti/sakit/izin,<br>
  monitoring kehadiran, laporan, dan TUKIN.
</p>

<p align="center">
  <a href="https://github.com/IT-BLKM/esensiv2/actions/workflows/ci.yml"><img src="https://github.com/IT-BLKM/esensiv2/actions/workflows/ci.yml/badge.svg" alt="CI"></a>
  <img src="https://img.shields.io/badge/Laravel-13.x-FF2D20?logo=laravel&logoColor=white" alt="Laravel 13">
  <img src="https://img.shields.io/badge/PHP-8.5-777BB4?logo=php&logoColor=white" alt="PHP 8.5">
  <img src="https://img.shields.io/badge/MariaDB-11-003545?logo=mariadb&logoColor=white" alt="MariaDB 11">
  <img src="https://img.shields.io/badge/Tailwind_CSS-4-06B6D4?logo=tailwindcss&logoColor=white" alt="Tailwind CSS 4">
  <img src="https://img.shields.io/badge/tests-Pest-D7168F?logo=pestphp&logoColor=white" alt="Pest">
</p>

<p align="center">
  <a href="#tentang">Tentang</a> ·
  <a href="#fitur">Fitur</a> ·
  <a href="#persyaratan">Persyaratan</a> ·
  <a href="#setup-lokal">Setup lokal</a> ·
  <a href="#perintah-penting">Perintah penting</a> ·
  <a href="#arsitektur">Arsitektur</a> ·
  <a href="#dokumentasi">Dokumentasi</a> ·
  <a href="#kolaborasi">Kolaborasi</a>
</p>

---

## Tentang

Rewrite total dari sistem **presensigps** (Laravel 8) menjadi aplikasi modern:
**Laravel 13 + PHP 8.5**, arsitektur *thin controller, fat action*, database MariaDB
lewat migration, dan **CI otomatis (Pint + PHPStan + Pest)** di setiap Pull Request.

Sistem ini mengelola absensi karyawan berbasis **GPS + foto + deteksi wajah**,
pengajuan cuti/sakit/dl dengan aturan PNS, serta monitoring dan laporan kehadiran.

> Dokumen rancangan database (sumber kebenaran untuk migration & pengembangan):
> **[`docs/database-design.md`](docs/database-design.md)**

---

## Fitur

| Area | Isi |
|---|---|
| **Presensi** | Absen masuk/keluar dengan foto (webcam), **wajah wajib terdeteksi**, koordinat GPS otomatis, cek radius terhadap salah satu lokasi kantor di server, kamera & tombol absen terlihat tanpa scroll, absen pulang ulang saat penggantian keterlambatan belum terpenuhi |
| **Jadwal kerja** | Master shift + penugasan per hari per pegawai (Senin–Minggu) + **hari libur nasional** yang tidak dihitung hari kerja + **WFH bergilir** dengan kelompok bebas (bisa lebih dari satu kelompok per pegawai) dan pola hari per kelompok |
| **Status pegawai** | Tandai pegawai aktif/nonaktif; pegawai nonaktif tidak bisa login, sesinya dicabut, dan dikecualikan dari rekap, TUKIN, serta seluruh laporan |
| **Cuti & pengajuan** | Tahunan, Bersalin, Alasan Penting, Besar, Sakit (termasuk rawat inap), Izin + DL; kuota tahunan + tabungan 2 tahun; hari libur tidak mengurangi kuota; pegawai dapat membatalkan pengajuan pending; approval dalam transaksi |
| **Monitoring** | Kehadiran harian, peta koordinat, rekap keterlambatan bulanan/tahunan |
| **Log aktivitas** | Jejak semua aktivitas pengguna: waktu WIB, akun, perangkat, IP, status, dan data masukan tersaring; halaman khusus admin dengan filter dan retensi otomatis |
| **Laporan** | Laporan bulanan per pegawai/semua pegawai, TL/PSW per hari, penanda `H!` untuk TL yang diganti, ekspor **PDF/Excel A4 portrait** dengan header Kemenkes |
| **TUKIN** | Rekap & rincian potongan tunjangan kinerja, nominal opsional per jabatan, kunci periode payroll, koreksi ber-audit, slip/berita acara PDF, rekap per departemen + tren 12 bulan, halaman TUKIN pegawai, aturan TL/PSW dapat diedit admin |
| **Keamanan** | Otorisasi per role, anti-IDOR, throttle login, foto absen tersimpan privat, periode payroll terkunci, tanpa SQL string concat |

---

## Persyaratan

- **PHP 8.5** (minimal 8.3) + ekstensi: `pdo_mysql`, `mbstring`, `dom`, `fileinfo`, `openssl`, `curl`
- **Composer 2**
- **MariaDB 11** (atau MySQL 8)
- **Node.js 20.19+** (atau 22.12+) & npm (untuk build asset Vite)
- **GitHub CLI** (`gh`) — untuk alur issue/PR tim

Cek kesiapan mesin:

```bash
php -v
composer check-platform-reqs
node -v && npm -v
```

---

## Setup lokal

```bash
# 1. Clone & install dependency
git clone https://github.com/IT-BLKM/esensiv2.git
cd esensiv2
composer install
npm install

# 2. Environment
cp .env.example .env
php artisan key:generate

# 3. Database
#    .env.example bawaan memakai sqlite agar bisa langsung jalan.
#    Untuk MariaDB/MySQL (sama seperti produksi & CI), buat database dulu lalu isi .env:
#    DB_CONNECTION=mysql   (atau mariadb)
#    DB_HOST=127.0.0.1  DB_PORT=3306  DB_DATABASE=esensiv2
#    DB_USERNAME=...    DB_PASSWORD=...
php artisan migrate --seed

# 4. Build asset & jalankan
npm run build
php artisan serve          # http://127.0.0.1:8000
```

> Butuh hot reload saat mengembangkan tampilan? Jalankan `npm run dev` di terminal
> terpisah (atau `composer run dev` bila tersedia).

### Akun demo (hanya non-produksi)

`php artisan migrate --seed` mengisi master data + 50 pegawai dengan riwayat presensi
tiga bulan (termasuk satu akun ketua dan satu akun uji tanpa data pegawai).
Password semua akun demo: `password`.

| Akun | Peran |
|---|---|
| `admin@esensi.test` | Admin |
| `pegawai@esensi.test` … `pegawai49@esensi.test` | Pegawai |
| `pegawai50@esensi.test` | Ketua (tetap tertaut ke data pegawai) |
| `tanpa-pegawai@esensi.test` | Akun uji tanpa data pegawai |

Di produksi `db:seed` **hanya** mengisi master data (departemen, shift, cuti, hari
libur, aturan TUKIN) tanpa akun demo. Buat admin pertama dengan
`php artisan admin:create admin@domain-resmi`.

### Konfigurasi lokasi kantor

Lokasi & radius absen dapat diubah admin lewat menu **Konfigurasi**. Nilai di tabel
`pengaturan` menang atas `config/presensi.php`; `.env` menjadi nilai awal/fallback:

```dotenv
PRESENSI_LAT=-6.200000      # lintang kantor
PRESENSI_LONG=106.800000    # bujur kantor
PRESENSI_RADIUS=150         # radius dalam meter
```

Default development memakai radius 25 km agar tidak perlu titik GPS sungguhan;
isi nilai produksi yang sebenarnya lewat menu Konfigurasi atau `.env`.

---

## Perintah penting

| Perintah | Fungsi |
|---|---|
| `php artisan migrate --seed` | Bangun database + data awal |
| `php artisan admin:create <email>` | Buat/reset akun admin pertama (produksi) |
| `php artisan ketua:aktifkan <email>` | Jadikan akun pegawai sebagai ketua penyetuju pengajuan |
| `php artisan pegawai:set-password-default` | Reset password awal seluruh akun pegawai — **jangan dijalankan di production** setelah pegawai mengganti password |
| `php artisan cuti:rollover-tahunan` | Rollover tabungan cuti tahunan (idempotent) |
| `php artisan log:bersihkan` | Hapus log aktivitas yang melewati masa simpan (default 365 hari; `--hari=0` hanya cek) |
| `php artisan presensi:import-lama` | Impor data lama presensigps, mis. `--since=2026-01-01`; pakai `--dry-run` dulu dan `--skip-jadwal` bila jadwal database sudah final (lihat [runbook ETL](docs/etl-runbook.md)) |
| `php artisan schedule:list` | Lihat task terjadwal (produksi menjalankan `schedule:run` tiap menit lewat cron) |
| `php artisan serve` | Server development |
| `npm run dev` | Vite watch (hot reload asset) |
| `npm run build` | Build asset untuk produksi |
| `vendor/bin/pint` | **Perbaiki** gaya kode otomatis |
| `vendor/bin/pint --test` | **Cek** gaya kode (seperti di CI) |
| `vendor/bin/pest` | Jalankan seluruh test |
| `vendor/bin/pest --filter=NamaTest` | Jalankan satu test |
| `vendor/bin/phpstan analyse` | Analisis statis (Larastan level 5 + baseline) |

---

## Continuous Integration

Setiap push & Pull Request menjalankan tiga job di **`.github/workflows/ci.yml`**:

1. **Pint** — `vendor/bin/pint --test`. Gagal = ada kode yang belum rapi → jalankan `vendor/bin/pint` lalu commit ulang.
2. **PHPStan** — `vendor/bin/phpstan analyse` (Larastan level 5 + baseline).
3. **Pest** — `vendor/bin/pest` di atas **MariaDB 11** (service), bukan sqlite, supaya sama dengan produksi. Ada guard yang memaksa `DB_CONNECTION=mysql` supaya test tidak diam-diam jalan di sqlite.

Catatan teknis: `phpunit.xml` bawaan Laravel menyetel test ke sqlite `:memory:` untuk lokal; di CI nilai
`DB_*` datang dari `env:` workflow dan menang karena `<env>` di phpunit.xml tidak menimpa environment
yang sudah ada.

**`main` dilindungi branch protection** — PR hanya bisa di-merge bila Pint, PHPStan, dan Pest hijau.

---

## Arsitektur

Prinsip: **thin controller, fat action** — controller hanya menerima request dan memanggil Action.

```
app/
├── Actions/          # Logika bisnis (StorePresensi, ApprovePengajuan, HitungSisaCuti, ...)
├── Services/         # Logika lintas fitur (rekap keterlambatan, Haversine)
├── Http/
│   ├── Controllers/  # Tipis: validate → authorize → Action → response
│   ├── Requests/     # FormRequest — semua validasi input di sini
│   └── Middleware/    # Role admin/pegawai
├── Policies/         # Otorisasi (anti-IDOR)
└── Models/
```

Aturan yang tidak boleh dilanggar (lihat [`docs/panduan-kolaborasi.md`](docs/panduan-kolaborasi.md)):

- ❌ Tidak ada `whereRaw` dengan konkatenasi string (SQL injection)
- ❌ Tidak ada `echo` sebagai response API — pakai response JSON terstruktur
- ❌ Tidak ada validasi manual yang tersebar di controller — pakai FormRequest
- ❌ Semua akses data dicek Policy (`authorize()`), bukan cek manual yang mudah terlewat

---

## Dokumentasi

Indeks lengkap: **[`docs/README.md`](docs/README.md)**.

| Dokumen | Isi |
|---|---|
| [`docs/arsitektur.md`](docs/arsitektur.md) | Lapisan aplikasi, peta domain, alur presensi/pengajuan/cuti/TUKIN, cara menambah fitur |
| [`docs/testing.md`](docs/testing.md) | Strategi test: lokal vs CI, pola per jenis, jebakan umum |
| [`docs/database-design.md`](docs/database-design.md) | Rancangan database final + aturan bisnis cuti, hari libur, dan TUKIN |
| [`docs/panduan-kolaborasi.md`](docs/panduan-kolaborasi.md) | Alur git/GitHub untuk tim: branch, commit, PR, merge, konflik |
| [`docs/konvensi-ui.md`](docs/konvensi-ui.md) | Design system, kontras, dua layout, konvensi komponen |
| [`docs/panduan-deployment.md`](docs/panduan-deployment.md) | Deploy self-hosted: server, update, cron scheduler, verifikasi pasca-deploy |
| [`docs/konfigurasi-environment.md`](docs/konfigurasi-environment.md) | Referensi semua variabel `.env` + checklist konfigurasi produksi |
| [`docs/checklist-rilis.md`](docs/checklist-rilis.md) | Checklist keamanan dan verifikasi sebelum produksi |
| [`docs/migrasi-data-awal.md`](docs/migrasi-data-awal.md) | Alur go-live tanpa dump lama: master, hari libur, saldo cuti, TUKIN |
| [`docs/etl-runbook.md`](docs/etl-runbook.md) | Langkah impor data lama presensigps (issue #56) |
| [`docs/adr/`](docs/adr/README.md) | Architecture Decision Records: keputusan desain + alasannya |
| [`CONTRIBUTING.md`](CONTRIBUTING.md) | Pola kode yang dipakai ulang (Action, Service, FormRequest, Policy, CRUD, test) |
| [Issues](https://github.com/IT-BLKM/esensiv2/issues) | Daftar tugas pengembangan dalam 9 fase (Fase 0–8) |

**Urutan baca untuk kontributor baru:**

1. README ini → pahami tujuan & cara menjalankan aplikasi.
2. [`docs/panduan-kolaborasi.md`](docs/panduan-kolaborasi.md) → alur branch, commit, PR.
3. [`docs/arsitektur.md`](docs/arsitektur.md) → peta domain & di mana perubahan ditaruh.
4. [`docs/testing.md`](docs/testing.md) + [`CONTRIBUTING.md`](CONTRIBUTING.md) → gaya kode & cara menguji.
5. [`docs/konvensi-ui.md`](docs/konvensi-ui.md) → konvensi tampilan.
6. [`docs/database-design.md`](docs/database-design.md) + [`docs/adr/`](docs/adr/README.md) → model data dan alasan keputusan.
7. [`docs/panduan-deployment.md`](docs/panduan-deployment.md) + [`docs/checklist-rilis.md`](docs/checklist-rilis.md) → saat menyiapkan rilis.

---

## Kolaborasi

**Baca [Panduan Kolaborasi GitHub](docs/panduan-kolaborasi.md) sebelum kontribusi pertama.**

Ringkasnya:

```bash
git switch main && git pull && composer install   # ambil terbaru
git switch -c feat/15-judul-tugas                 # branch per tugas
vendor/bin/pint && vendor/bin/phpstan analyse && vendor/bin/pest   # wajib hijau
git push && gh pr create --fill --base main       # buka PR
```

- **Penulis kode menulis test** untuk fiturnya di PR yang sama.
- **QA** menulis kriteria diterima pada issue, me-review isi test, dan melakukan UAT manual sebelum rilis.
- Semua pekerjaan dikelola lewat **Issues + Projects board** (Fase 0–8).

---

## Catatan keamanan & privasi

- Repo ini bersih: **tidak ada** dump SQL, data pribadi (NIP/no HP), maupun foto absen yang boleh masuk git.
- `.env` tidak pernah di-commit. `.env.example` hanya berisi templat.
- Password disimpan ter-hash (Argon2id; bcrypt lama di-rehash saat login). Password awal
  pegawai hasil ETL wajib diganti setelah go-live — lihat [`docs/checklist-rilis.md`](docs/checklist-rilis.md).
- Foto absen disimpan di **disk privat** (di luar `public/`), diakses hanya lewat route ter-auth.

---

## Troubleshooting

| Gejala | Solusi |
|---|---|
| `SQLSTATE[HY000] Connection refused` | MariaDB belum jalan / `DB_*` di `.env` belum diisi |
| `MissingAppKeyException` | `cp .env.example .env && php artisan key:generate` |
| Test gagal soal foreign key / tabel tak dikenal | `php artisan migrate:fresh --seed` atau jalankan ulang `vendor/bin/pest` |
| `Unable to locate file in Vite manifest` | `npm run build` (atau jalankan `npm run dev`) |
| Pint gagal padahal lokal aman | `composer update laravel/pint` lalu `vendor/bin/pint` |
| `vite` error saat build | `npm install` ulang |

---

<p align="center">
  <sub>IT BLKM · esensiv2</sub>
</p>
