# ADR 0010: Aplikasi UTC, tanggal absensi memakai zona kantor

- **Status:** Diterima

## Konteks

Laravel berjalan dengan `config('app.timezone') = UTC`, sedangkan kantor beroperasi
di Asia/Jakarta. Antara pukul 00:00–07:00 WIB, "hari ini" versi UTC masih tanggal
kemarin, sehingga absensi bisa tercatat di hari yang salah.

## Keputusan

- Aplikasi tetap UTC (aman untuk penyimpanan timestamp).
- Semua penilaian **tanggal absensi** ("hari ini", "bulan ini", hari kerja)
  memakai `config('presensi.zona_waktu')` (default `Asia/Jakarta`).
- Scheduler rollover cuti juga diberi `->timezone(config('presensi.zona_waktu'))`.

## Konsekuensi

- Tanggal yang dilihat pegawai selalu tanggal kantor.
- Developer harus sadar konteks: timestamp disimpan UTC, tetapi logika tanggal
  memakai zona kantor. Jangan memakai `now()` mentah untuk tanggal absensi.
- Test wajib mengunci waktu dengan `travelTo(..., 'Asia/Jakarta')`.
