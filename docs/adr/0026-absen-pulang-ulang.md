# ADR 0026: Absen pulang ulang untuk memenuhi penggantian keterlambatan

- **Status:** Diterima
- **Terkait:** [ADR-0007](0007-kunci-periode-tukin.md), [ADR-0016](0016-snapshot-jam-shift.md), [ADR-0025](0025-log-aktivitas.md)

## Konteks

Pegawai yang terlambat 1–30 menit wajib pulang setelah target penggantian
(`jam_pulang` shift + menit terlambat) agar potongan TL dihapus. Bila pegawai
lupa dan absen pulang tepat pada jam pulang normal, baris presensi sudah
tertutup (`jam_keluar` terisi) dan absen pulang berikutnya ditolak dengan
`409 sudah_keluar`. Satu-satunya jalan adalah koreksi admin yang tersembunyi.

Karena itu pegawai yang menyadari kesalahan sebelum meninggalkan kantor tidak
punya cara memperbaiki jam pulangnya sendiri.

## Keputusan

1. **Absen pulang ulang pada hari yang sama** diizinkan lewat endpoint
   `POST /presensi` (jenis `keluar`) bila:
   - baris presensi hari ini berstatus `hadir`, sudah punya `jam_masuk`, dan
     `jam_keluar` tidak kosong;
   - penggantian keterlambatan baris itu **bisa diganti** (1–30 menit) dan
     **belum terpenuhi** (`bisaDiganti = true`, `terpenuhi = false`);
   - periode TUKIN bulan berjalan belum dikunci;
   - waktu baru **lebih lambat** dari `jam_keluar` sebelumnya (klik ganda pada
     detik yang sama tetap ditolak sebagai `sudah_keluar`).
2. Re-checkout melewati validasi yang sama dengan absen pulang biasa: shift
   dari snapshot saat masuk, radius kantor kecuali WFH, foto & wajah, serta
   konfirmasi bila pulang sebelum jam shift.
3. Bila berhasil, baris yang sama diperbarui: `jam_keluar`, `foto_keluar`, dan
   `koordinat_keluar` diganti. Foto keluar lama dihapus setelah transaksi
   berhasil. Snapshot `penggantian_keterlambatan` dihitung ulang dari baris
   presensi dengan mengabaikan snapshot lama (`abaikanSnapshot`), lalu disimpan
   ulang. Respons JSON menandai `diganti: true`.
4. Halaman presensi menampilkan tombol **Absen Pulang Ulang** hanya saat
   penggantian masih tertunda dan periode belum terkunci. Tombol membuka
   `/presensi?absen_pulang_ulang=1` (mode `keluar-ulang`) agar kamera dan
   lokasi tidak menyala otomatis saat pegawai hanya melihat status. Parameter
   URL hanya tampilan; seluruh aturan tetap diperiksa di server. Setelah
   berhasil, halaman kembali ke URL presensi biasa.
5. Koreksi untuk kondisi lain (tanpa keterlambatan, penggantian sudah
   terpenuhi, tanggal lampau, atau periode terkunci) tetap melalui area koreksi
   admin.

## Konsekuensi

- Pegawai dapat memenuhi penggantian keterlambatan sendiri pada hari yang sama
  tanpa membuka akses edit bebas untuk `jam_keluar`.
- Absen pulang ulang boleh diulang selama penggantian belum terpenuhi, asal
  jamnya makin lambat.
- Tidak ada tabel riwayat baru: jejak permintaan ada di log aktivitas
  (ADR-0025), sedangkan snapshot `penggantian_keterlambatan` menyimpan hasil
  terbaru. Admin tetap dapat memeriksa perubahan lewat log.
- Shift yang absen pulangnya jatuh setelah tengah malam (shift malam) belum
  mendapat absen pulang ulang lintas hari; batasnya tetap hari presensi.
