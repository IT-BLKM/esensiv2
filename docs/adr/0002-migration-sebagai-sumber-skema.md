# ADR 0002: Migration sebagai sumber kebenaran skema

- **Status:** Diterima

## Konteks

Database lama dikelola manual lewat phpMyAdmin, sehingga skema produksi, dump,
dan kode bisa berbeda. Perubahan kolom tidak tercatat dan sulit diulang.

## Keputusan

Semua perubahan skema lewat **migration Laravel** di `database/migrations/`.
Rancangan tabel dan aturan bisnis didokumentasikan di
[`../database-design.md`](../database-design.md). Dump SQL tidak pernah masuk repo.

## Konsekuensi

- Skema bisa dibangun ulang dari nol (`php artisan migrate:fresh`).
- Perubahan skema harus melewati review PR seperti kode.
- Dump lama yang dibuat sebelum migration terbaru **wajib dimigrasikan dulu**
  sebelum ETL (contoh: kolom `saldo_cuti.sumber`).
- Perbedaan kecil antar-driver (SQLite vs MariaDB) tetap harus diuji; lihat
  ADR-0009.
