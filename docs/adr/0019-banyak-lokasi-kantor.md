# ADR 0019: Banyak lokasi kantor untuk validasi absen

- **Status:** Diterima

## Konteks

Awalnya hanya ada satu titik kantor (lintang, bujur, radius) di `pengaturan`.
Bila organisasi punya kantor cabang atau lokasi kegiatan lain, pegawai di sana
selalu ditolak radius atau admin harus memindah titik secara manual.

## Keputusan

- Tabel `lokasi_kantor` menyimpan banyak titik (nama, lintang, bujur, radius).
- Validasi absen menerima koordinat bila berada dalam radius **salah satu**
  lokasi; pesan penolakan memakai lokasi terdekat.
- Halaman presensi & monitoring mengirim seluruh lokasi ke JavaScript dan
  menampilkan peta/indikator radius berdasarkan lokasi terdekat.
- Admin dapat menambah, mengubah, dan menghapus lokasi di halaman Konfigurasi;
  lokasi terakhir tidak boleh dihapus.
- `config/presensi.php` (dan `.env`) tetap menjadi fallback bila tabel kosong.

## Konsekuensi

- Satu pegawai bisa absen dari kantor mana pun yang terdaftar.
- Data `lokasi_*` lama di `pengaturan` dipindahkan oleh migration lalu dihapus.
- Radius yang berbeda per lokasi dimungkinkan.
