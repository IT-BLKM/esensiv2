# ADR 0004: Tiga role: admin, pegawai, ketua

- **Status:** Diterima

## Konteks

Sistem lama membedakan admin dan pegawai, tetapi persetujuan pengajuan perlu
dilakukan oleh pegawai senior (ketua) tanpa memberinya akses penuh ke master data.

## Keputusan

Satu kolom `user.role` dengan tiga nilai:

- `admin` — seluruh area admin + panel persetujuan.
- `pegawai` — area pegawai, dibatasi Policy ke data sendiri.
- `ketua` — **pegawai dengan tambahan hak** menyetujui/menolak pengajuan;
  hanya route panel persetujuan (`role:admin,ketua`) yang dibuka.

Tidak ada tabel role/permission terpisah. Middleware `role` menjadi lapisan
pertama; Policy tetap menjadi penentu akhir.

## Konsekuensi

- Ketua tetap bisa memakai area pegawai (presensi, pengajuan, TUKIN pribadi).
- Menambah role baru berarti menyentuh middleware, route group, Policy, dan
  seeder user.
- Ketua tidak otomatis boleh mengubah master data.
