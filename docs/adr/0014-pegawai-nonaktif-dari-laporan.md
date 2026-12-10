# ADR 0014: Pegawai nonaktif dikecualikan dari laporan

- **Status:** Diterima

## Konteks

Pegawai yang sudah tidak bertugas (pindah, pensiun, berhenti) tetap memiliki
riwayat presensi dan pengajuan. Tanpa penanda, mereka terus muncul di rekap absen
dan rekap potongan TUKIN, sehingga angka periode berjalan membengkak dan
potongan terlihat seolah masih berlaku.

## Keputusan

- Tambah `pegawai.aktif` (boolean, default `true`, ber-index).
- Admin dapat mengubah status dari form tambah/ubah pegawai; daftar master
  menampilkan badge **Tidak aktif**.
- Model `Pegawai` memiliki scope `aktif()`.
- Scope diterapkan pada query rekap/laporan: rekap kehadiran, matriks laporan
  semua pegawai, rekap TUKIN, tren TUKIN, monitoring kehadiran, serta pilihan
  pegawai di halaman Laporan dan TUKIN.
- Data master, detail historis per pegawai, dan area koreksi presensi tetap
  menampilkan pegawai nonaktif.

## Konsekuensi

- Riwayat tidak dihapus; hanya tidak ikut agregat.
- Menonaktifkan pegawai tidak menghapus akun login. Bila nanti akun juga harus
  diblokir, perlu keputusan terpisah (mis. cek `aktif` saat login dan cabut sesi).
- Setiap query laporan baru wajib menambahkan `aktif()`; ini aturan yang harus
  dijaga di review.
