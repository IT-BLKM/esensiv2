# ADR 0017: Shift malam lintas tengah malam

- **Status:** Diterima

## Konteks

Aplikasi menyimpan satu baris presensi per pegawai per tanggal, dengan `jam_masuk`
dan `jam_keluar` bertipe TIME. Shift seperti 22:00–06:00 membuat absen pulang
terjadi di tanggal berikutnya, padahal barisnya tercatat di tanggal masuk.

## Keputusan

- Shift dianggap lintas hari bila `jam_pulang <= jam_masuk`.
- `TentukanWaktuShiftAction` menjadi satu-satunya penerjemah jam shift + tanggal
  menjadi waktu absolut: jam pulang di H+1, dan absen keluar ikut H+1 bila
  jamnya <= jam masuk.
- Saat absen pulang setelah tengah malam, `StorePresensiAction` mencari baris
  kemarin yang masih terbuka dan shift-nya lintas hari.
- Perhitungan TL/PSW/penggantian/batas akhir pulang memakai waktu absolut itu.

## Konsekuensi

- Tanggal presensi tetap tanggal masuk; laporan bulanan mengikuti tanggal itu.
- Absen masuk setelah tengah malam untuk shift yang dimulai kemarin belum
  didukung penuh; absen masuk diharapkan pada tanggal shift dimulai.
- Shift normal tidak berubah perilakunya.
