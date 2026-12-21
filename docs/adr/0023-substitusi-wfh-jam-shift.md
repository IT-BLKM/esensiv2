# ADR 0023: Substitusi WFH tidak boleh merusak jam shift pegawai

- **Status:** Diterima
- **Terkait:** [ADR-0011](0011-wfh-bergilir.md), [ADR-0017](0017-shift-malam.md), [ADR-0021](0021-wfh-jadwal-shift-terjadwal.md)

## Konteks

Rolling WFH dan jadwal per tanggal mengganti shift pegawai dengan `JWFH`
(kelompok yang WFH) atau `JK02` (kelompok lain pada hari pola). Penggantian itu
semula hanya melihat kode shift yang dikecualikan.

Akibatnya shift yang jamnya berbeda dari shift siang ikut tertimpa:

- Shift malam (mis. 22:00–06:00) berubah menjadi `JWFH` 07:30–16:30. Saat absen
  pulang setelah tengah malam, baris kemarin tidak lagi dikenali sebagai shift
  lintas hari sehingga pegawai tidak bisa absen pulang.
- Shift pagi yang mulai sebelum `JWFH` tidak bisa absen masuk karena jam buka
  shift pengganti lebih lambat.
- Bila baris `JWFH`/`JK02` tidak ada, atau `JWFH` tidak ditandai `wfh`, pegawai
  yang WFH mendapat shift kantor dan ditolak validasi radius saat absen dari
  rumah.

## Keputusan

1. Shift pengganti hanya dipakai bila **kompatibel** dengan shift terjadwal:
   shift terjadwal bukan lintas tengah malam, `awal_masuk` pengganti tidak lebih
   lambat, dan `jam_pulang` pengganti tidak lebih awal.
2. Keputusan WFH (kelompok pada jadwal/rolling) dipisahkan dari shift pengganti
   dan tetap dipakai untuk melewati validasi radius, termasuk saat absen pulang
   shift malam yang dinilai pada tanggal presensinya.
3. Mengaktifkan rolling WFH mewajibkan master `JWFH` (bertanda `wfh`) dan
   `JK02` tersedia; halaman Konfigurasi memberi peringatan bila belum lengkap.
4. Halaman presensi menawarkan absen pulang untuk baris kemarin yang masih
   terbuka pada shift lintas hari, bukan absen masuk lagi.
5. Jam pulang shift WFH mengikuti shift yang terjadwal hari itu (16:00
   Senin-Kamis, 16:30 Jumat), bukan jam pulang master `JWFH` yang hanya satu
   nilai. Saat absen pulang, gerbang jam pulang memakai snapshot
   `shift_jam_pulang` dari baris presensi agar perubahan master shift tidak
   mengunci pegawai yang sudah absen masuk.

## Konsekuensi

- Shift malam dan shift khusus tetap memakai jamnya sendiri; WFH hanya
  melonggarkan radius.
- Pegawai tidak lagi terjebak tanpa tombol absen pulang setelah tengah malam.
- Bila shift pengganti tidak kompatibel, rekap menampilkan shift asli pegawai,
  bukan label WFH; status WFH tetap terlihat pada validasi radius dan halaman
  presensi.
