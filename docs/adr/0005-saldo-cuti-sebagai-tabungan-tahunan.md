# ADR 0005: `saldo_cuti` sebagai tabungan tahunan, pemakaian diturunkan dari presensi

- **Status:** Diterima

## Konteks

Cuti tahunan PNS memiliki kuota tahunan, tabungan maksimal 2 tahun, batas carry-over,
dan penangguhan. Menyimpan "sisa" sebagai satu angka yang dikurangi saat approve
mudah menjadi salah saat pengajuan dibatalkan, ditangguhkan, atau dipecah.

## Keputusan

- `saldo_cuti` menyimpan **tabungan per pegawai, per jenis cuti, per tahun sumber**
  (bukan sisa tahun berjalan), dengan kolom `sumber` (etl/admin/rollover/
  ditangguhkan/manual) dan flag `ditangguhkan`.
- Approve pengajuan **tidak mengurangi** `saldo_cuti`; approve membuat baris
  `presensi` untuk hari kerja.
- Pemakaian dihitung dari `presensi`, lalu dibebankan FIFO ke tabungan lama
  sebelum kuota tahun berjalan (`HitungSisaTahunanAction`).
- Hanya baris turunan sistem (`rollover`, `ditangguhkan`) yang boleh dihitung
  ulang otomatis; baris `admin`/`etl`/`manual` tidak pernah ditimpa.

## Konsekuensi

- Satu sumber kebenaran untuk pemakaian: `presensi`.
- Perhitungan lebih kompleks dan wajib dites (batas tahun, pemotongan C03,
  penangguhan, cuti bersalin yang menghanguskan kuota).
- Membatalkan/menangguhkan pengajuan cukup mengubah presensi + baris saldo
  turunan, bukan menebak-nebak angka sisa.
