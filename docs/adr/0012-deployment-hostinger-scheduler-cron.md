# ADR 0012: Deploy shared hosting + scheduler lewat cron

- **Status:** Diterima

## Konteks

Aplikasi di-host di Hostinger (shared hosting, PHP 8.5 via `/opt/alt/php85`),
bukan server yang dikelola penuh. Tidak ada worker daemon jangka panjang yang
bisa diandalkan, dan `proc_open` bisa dimatikan.

## Keputusan

- Document root mengarah ke `public/`.
- Scheduler dijalankan lewat cron **setiap menit**:
  `php artisan schedule:run`, dengan path absolut binary PHP 8.5 dan `artisan`.
- Tidak memakai `schedule:work` (daemon tidak cocok untuk shared hosting).
- Queue belum memakai worker karena belum ada job queued; bila nanti ada,
  tambahkan cron `queue:work --stop-when-empty`.
- Rollover cuti tetap idempotent dan bisa dipanggil lazy bila cron terlewat.

## Konsekuensi

- Satu baris cron mengurus semua task terjadwal.
- `proc_open` harus aktif agar scheduler bisa menjalankan perintah; alternatifnya
  cron langsung ke command tertentu.
- Zona waktu server tidak relevan karena jadwal sudah memakai zona kantor.
- Prosedur lengkap: [`../panduan-deployment.md`](../panduan-deployment.md).
