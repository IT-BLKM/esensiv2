# ADR 0003: Argon2id untuk hash baru, bcrypt lama tetap bisa login

- **Status:** Diterima

## Konteks

Data pegawai berasal dari sistem lama yang menyimpan hash bcrypt. Memaksa semua
pegawai mengganti password saat migrasi akan mengganggu operasional, tetapi
membiarkan bcrypt selamanya melemahkan keamanan.

## Keputusan

- Hash **baru** selalu Argon2id (`HASH_DRIVER=argon2id_bcrypt`).
- Verifikasi menerima Argon2id **dan** bcrypt lama lewat `LegacyAwareHasher`.
- Saat login berhasil dengan bcrypt lama, hash otomatis di-rehash ke Argon2id
  (`HASH_REHASH_ON_LOGIN=true`).

## Konsekuensi

- Pegawai lama bisa login tanpa reset massal.
- Parameter Argon lebih mahal dari bcrypt; server dengan RAM kecil perlu
  menurunkan `ARGON_MEMORY` setelah benchmark.
- Hash admin dari sistem lama **tidak diimpor** oleh ETL; akun admin dibuat ulang.
- Login tetap menjalankan satu verifikasi hash dummy untuk identitas yang tidak
  ditemukan, agar waktu respons tidak membocorkan akun mana yang valid.
