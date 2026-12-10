# ADR 0018: Pegawai nonaktif tidak bisa login

- **Status:** Diterima

## Konteks

ADR-0014 menandai pegawai nonaktif agar keluar dari laporan, tetapi akun
login-nya masih bisa dipakai dan sesi yang sudah ada tetap hidup.

## Keputusan

- Login ditolak bila `pegawai.aktif = false`, dengan pesan generik yang sama
  seperti kredensial salah (mencegah enumerasi akun).
- Saat admin menonaktifkan pegawai, seluruh sesi akun tersebut dicabut dan
  `remember_token` dirotasi.
- Admin tanpa data pegawai tetap bisa login.

## Konsekuensi

- Pegawai nonaktif langsung keluar dari perangkat yang sedang dipakai.
- Menonaktifkan pegawai tidak menghapus data atau akunnya; mengaktifkan lagi
  cukup mengubah flag.
