# Dokumentasi esensiv2

Indeks seluruh dokumentasi. Mulai dari sini bila baru bergabung.

---

## 1. Urutan baca

### Developer baru

1. [`../README.md`](../README.md) — apa aplikasi ini & cara menjalankannya.
2. [`panduan-kolaborasi.md`](panduan-kolaborasi.md) — branch, commit, PR, merge.
3. [`arsitektur.md`](arsitektur.md) — lapisan aplikasi & peta domain.
4. [`konvensi-ui.md`](konvensi-ui.md) + [`../CONTRIBUTING.md`](../CONTRIBUTING.md) — gaya kode & tampilan.
5. [`testing.md`](testing.md) — cara menulis dan menjalankan test.
6. [`database-design.md`](database-design.md) — skema & aturan bisnis.
7. [`adr/`](adr/README.md) — keputusan desain beserta alasannya.

### QA

1. [`../README.md`](../README.md) §akun demo
2. [`arsitektur.md`](arsitektur.md) §domain yang diuji
3. [`testing.md`](testing.md)
4. [`checklist-rilis.md`](checklist-rilis.md)

### Operasional / rilis

1. [`panduan-deployment.md`](panduan-deployment.md)
2. [`konfigurasi-environment.md`](konfigurasi-environment.md)
3. [`checklist-rilis.md`](checklist-rilis.md)
4. [`migrasi-data-awal.md`](migrasi-data-awal.md) atau [`etl-runbook.md`](etl-runbook.md)

---

## 2. Daftar dokumen

| Dokumen | Isi | Diperbarui saat |
|---|---|---|
| [`arsitektur.md`](arsitektur.md) | Lapisan aplikasi, peta domain, alur presensi/pengajuan/cuti/TUKIN, cara menambah fitur | Menambah domain atau mengubah alur besar |
| [`testing.md`](testing.md) | Stack test, environment lokal vs CI, pola per jenis test, jebakan | Mengubah strategi test / CI |
| [`database-design.md`](database-design.md) | Skema final + aturan bisnis cuti, hari libur, TUKIN | Setiap migration baru |
| [`panduan-kolaborasi.md`](panduan-kolaborasi.md) | Alur git/GitHub, konvensi branch/commit/PR, konflik | Mengubah proses tim |
| [`konvensi-ui.md`](konvensi-ui.md) | Design system, warna, komponen, layout | Menambah komponen/pola UI |
| [`panduan-deployment.md`](panduan-deployment.md) | Deploy self-hosted, update, cron scheduler | Mengubah cara deploy |
| [`konfigurasi-environment.md`](konfigurasi-environment.md) | Referensi semua variabel `.env` | Menambah variabel environment |
| [`checklist-rilis.md`](checklist-rilis.md) | Pemeriksaan keamanan sebelum produksi | Menjelang rilis |
| [`migrasi-data-awal.md`](migrasi-data-awal.md) | Go-live manual (master, saldo cuti, TUKIN) | Bila ETL tidak bisa dipakai |
| [`etl-runbook.md`](etl-runbook.md) | Impor data lama `presensigps` | Mengubah ETL / jendela impor |
| [`adr/`](adr/README.md) | Keputusan arsitektur + alasan | Setiap keputusan desain baru |
| [`../CONTRIBUTING.md`](../CONTRIBUTING.md) | Pola kode yang dipakai ulang | Menambah pola/konvensi baru |

---

## 3. Checklist onboarding developer

### Hari pertama

- [ ] Minta akses repo GitHub + board Issues/Projects.
- [ ] Install PHP 8.5, Composer 2, MariaDB, Node.js, `gh`.
- [ ] Clone, `composer install`, `npm install`, `cp .env.example .env`,
      `php artisan key:generate`.
- [ ] `php artisan migrate --seed` lalu login sebagai `admin@esensi.test` / `password`.
- [ ] `vendor/bin/pest` hijau dan `vendor/bin/pint --test` hijau.
- [ ] Baca dokumen §1 urutan baca.

### Sebelum PR pertama

- [ ] Buat branch dari `main` terbaru (`git switch main && git pull`).
- [ ] Pilih satu issue kecil, tulis test lebih dulu bila memungkinkan.
- [ ] Jalankan Pint, PHPStan, dan Pest.
- [ ] Buka PR dengan deskripsi: masalah, solusi, cara verifikasi.

### Hal yang paling sering ditanyakan

| Pertanyaan | Jawaban |
|---|---|
| Di mana aturan bisnis ditaruh? | Action di `app/Actions/<Domain>/`, bukan controller |
| Kenapa test lokal sqlite tapi CI MariaDB? | Cepat di lokal, akurat di CI — lihat [ADR-0009](adr/0009-sqlite-lokal-mariadb-ci.md) |
| Kenapa sisa cuti tidak dikurangi saat approve? | Pemakaian diturunkan dari presensi — lihat [ADR-0005](adr/0005-saldo-cuti-sebagai-tabungan-tahunan.md) |
| Kenapa shift tidak boleh dibaca langsung? | WFH mengubah shift efektif — lihat [ADR-0011](adr/0011-wfh-bergilir.md) |
| Bagaimana menambah variabel `.env`? | Tambahkan ke `.env.example` + [`konfigurasi-environment.md`](konfigurasi-environment.md) |

---

## 4. Aturan merawat dokumentasi

1. **Satu PR = dokumentasi yang ikut berubah.** Mengubah perilaku tanpa
   memperbarui dokumen terkait dianggap PR belum selesai.
2. Migration baru → perbarui `database-design.md`.
3. Variabel environment baru → perbarui `.env.example` dan
   `konfigurasi-environment.md`.
4. Keputusan arsitektur baru → tambah ADR (jangan edit ADR lama; buat yang baru
   dengan status menggantikan).
5. Dokumen dalam Bahasa Indonesia, contoh kode dalam bahasa Inggris.
6. Jangan menaruh rahasia, NIP, atau data pribadi di dokumen.
