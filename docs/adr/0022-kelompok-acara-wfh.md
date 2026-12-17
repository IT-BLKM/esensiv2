# ADR 0022: Kelompok acara WFH terpisah dari kelompok rolling

- **Status:** Diterima
- **Terkait:** [ADR-0015](0015-wfh-fleksibel-dan-beriwayat.md)

## Konteks

WFH satu hari tertentu (mis. 23 Desember dan 4 Januari) butuh kelompok sendiri
agar bisa ditargetkan lewat `wfh_jadwal` dan keanggotaan pegawai. Sebelumnya
satu daftar `pengaturan.wfh_grup` dipakai untuk urutan giliran rolling sekaligus
daftar kelompok yang sah untuk jadwal dan penugasan. Menambah `23DES`/`4JAN` ke
daftar itu membuat keduanya mendapat minggu giliran penuh dan menggeser rotasi
A/B.

## Keputusan

- `pengaturan.wfh_grup` hanya berisi kelompok yang ikut giliran rolling
  (urutan = urutan giliran).
- `pengaturan.wfh_grup_acara` berisi kelompok acara/khusus yang boleh dipakai
  `wfh_jadwal` dan keanggotaan pegawai, tetapi tidak pernah dipilih rolling.
- Validasi jadwal/penugasan memakai gabungan keduanya; rotasi, pola hari, dan
  kelompok acuan hanya memakai daftar rolling.

## Konsekuensi

- Menambah atau menghapus kelompok acara tidak mengubah giliran rolling.
- Keanggotaan dan jadwal kelompok acara tetap ber-tanggal, jadi laporan lampau
  tidak berubah.
- Kelompok acara tidak punya pola hari rolling; `wfh_jadwal` berlaku tanpa
  melihat pola.
