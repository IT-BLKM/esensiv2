# Architecture Decision Records (ADR)

Catatan keputusan arsitektur: **apa yang diputuskan, mengapa, dan apa akibatnya.**
Tujuannya agar developer berikutnya tidak membongkar keputusan lama tanpa tahu
alasannya.

- Satu keputusan = satu file, nomor berurutan, tidak pernah dihapus.
- Bila keputusan berubah, buat ADR baru dengan status **Menggantikan ADR-XXXX**;
  ADR lama diberi status **Digantikan oleh ADR-YYYY**.
- Format singkat: Konteks → Keputusan → Konsekuensi.
- ADR tidak menggantikan dokumentasi teknis; detail implementasi tetap di
  `docs/arsitektur.md` dan docblock kode.

## Daftar

| Nomor | Judul | Status |
|---|---|---|
| [0001](0001-rewrite-laravel-13-thin-controller-fat-action.md) | Rewrite ke Laravel 13 dengan thin controller, fat action | Diterima |
| [0002](0002-migration-sebagai-sumber-skema.md) | Migration sebagai sumber kebenaran skema | Diterima |
| [0003](0003-argon2id-dan-bcrypt-lama.md) | Argon2id untuk hash baru, bcrypt lama tetap bisa login | Diterima |
| [0004](0004-role-admin-pegawai-ketua.md) | Tiga role: admin, pegawai, ketua | Diterima |
| [0005](0005-saldo-cuti-sebagai-tabungan-tahunan.md) | `saldo_cuti` sebagai tabungan tahunan, pemakaian diturunkan dari presensi | Diterima |
| [0006](0006-foto-presensi-disk-privat.md) | Foto presensi di disk privat | Diterima |
| [0007](0007-kunci-periode-tukin.md) | Kunci periode TUKIN + koreksi ber-audit | Diterima |
| [0008](0008-etl-idempoten-jendela-tanggal.md) | ETL idempoten dengan jendela tanggal | Diterima |
| [0009](0009-sqlite-lokal-mariadb-ci.md) | SQLite di lokal, MariaDB di CI | Diterima |
| [0010](0010-zona-waktu-kantor.md) | Aplikasi UTC, tanggal absensi memakai zona kantor | Diterima |
| [0011](0011-wfh-bergilir.md) | WFH bergilir per kelompok, lewat shift efektif | Diterima |
| [0012](0012-deployment-hostinger-scheduler-cron.md) | Deploy shared hosting + scheduler lewat cron | Diterima |
| [0013](0013-wfh-dua-kelompok.md) | Pegawai bisa berada di dua kelompok WFH | Digantikan oleh 0015 |
| [0014](0014-pegawai-nonaktif-dari-laporan.md) | Pegawai nonaktif dikecualikan dari laporan | Diterima |
| [0015](0015-wfh-fleksibel-dan-beriwayat.md) | Kelompok WFH fleksibel, pola hari, dan riwayat berlaku | Diterima |
| [0016](0016-snapshot-jam-shift.md) | Snapshot jam shift pada baris presensi | Diterima |
| [0017](0017-shift-malam.md) | Shift malam lintas tengah malam | Diterima |
| [0018](0018-pegawai-nonaktif-tidak-bisa-login.md) | Pegawai nonaktif tidak bisa login | Diterima |
| [0019](0019-banyak-lokasi-kantor.md) | Banyak lokasi kantor untuk validasi absen | Diterima |
| [0020](0020-satu-shift-per-hari.md) | Satu shift per hari per pegawai | Diterima (batasan domain) |
| [0021](0021-wfh-jadwal-shift-terjadwal.md) | Jadwal WFH per tanggal tidak memaksa JK02 untuk pegawai lain | Diterima |
| [0022](0022-kelompok-acara-wfh.md) | Kelompok acara WFH terpisah dari kelompok rolling | Diterima |
| [0023](0023-substitusi-wfh-jam-shift.md) | Substitusi WFH tidak boleh merusak jam shift pegawai | Diterima |
| [0024](0024-mode-penugasan-kelompok-wfh.md) | Mode penugasan kelompok WFH eksplisit (tambah/ganti/lepas) | Diterima |
| [0025](0025-log-aktivitas.md) | Log aktivitas pengguna terpusat | Diterima |
| [0026](0026-absen-pulang-ulang.md) | Absen pulang ulang untuk memenuhi penggantian keterlambatan | Diterima |
