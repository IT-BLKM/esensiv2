# ADR 0016: Snapshot jam shift pada baris presensi

- **Status:** Diterima

## Konteks

TL/PSW dibaca dari relasi `presensi.id_jam_kerja` ke master `jam_kerja`.
Mengubah jam satu shift (mis. koreksi `jam_pulang`) diam-diam mengubah
perhitungan semua presensi lama yang menunjuk shift itu.

## Keputusan

- Tambah `presensi.shift_jam_masuk` dan `shift_jam_pulang` sebagai salinan jam
  shift saat absen dicatat.
- Diisi saat absen masuk, dilengkapi saat absen pulang untuk baris lama,
  diisi ETL dari shift lama, dan diisi koreksi manual dari shift yang dipilih.
- Semua perhitungan TL/PSW/PSW4/penggantian memakai snapshot bila ada,
  dan fallback ke relasi shift untuk data lama.
- Migration mem-backfill baris lama dari master shift saat itu.

## Konsekuensi

- Edit master shift hanya berdampak ke presensi baru.
- Hapus shift lewat aplikasi tetap ditolak bila masih dipakai presensi.
- Menghapus shift lewat database langsung tetap menyisakan snapshot, sehingga
  TL/PSW lama tidak hilang.
