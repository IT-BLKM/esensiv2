# ADR 0015: Kelompok WFH fleksibel dengan pola hari dan riwayat berlaku

- **Status:** Diterima
- **Menggantikan:** [ADR-0013](0013-wfh-dua-kelompok.md)

## Konteks

Model A/B dengan satu kolom `kelompok` (dan tambahan `kelompok_kedua`) tidak
cukup: jumlah kelompok bisa lebih dari dua, WFH tidak harus sepanjang minggu,
dan laporan lampau berubah bila kelompok atau minggu acuan diubah.

## Keputusan

- Daftar kelompok bebas (bukan hanya A/B) disimpan di `pengaturan.wfh_grup`;
  urutannya menentukan giliran mingguan.
- Keanggotaan pegawai ada di `pegawai_wfh_kelompok` **ber-tanggal**
  (`mulai`, `sampai`), sehingga satu pegawai boleh berada di banyak kelompok
  dan riwayatnya tidak hilang.
- Pola hari per kelompok ada di `wfh_hari`. Tanpa baris = WFH semua hari kerja;
  bila ada, hanya hari tersebut yang memakai `JWFH`.
- Konfigurasi yang berlaku per tanggal disimpan di `wfh_konfigurasi_histori`.
  `TentukanShiftEfektifAction` membacanya sesuai tanggal yang dihitung.
- Kolom `pegawai.kelompok` dan `kelompok_kedua` dipindahkan ke tabel baru lalu dihapus.

## Konsekuensi

- Menambah kelompok, mengubah pola hari, atau memindah pegawai hanya berlaku
  sejak tanggal perubahan; laporan lampau tetap.
- Setiap penyimpanan pengaturan/pola dan penugasan kelompok menulis riwayat.
- Tabel bertambah, tetapi sumber kebenaran menjadi tunggal dan dapat diaudit.
