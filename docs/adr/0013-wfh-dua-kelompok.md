# ADR 0013: Pegawai bisa berada di dua kelompok WFH

- **Status:** Digantikan oleh [ADR-0015](0015-wfh-fleksibel-dan-beriwayat.md)

## Konteks

Rolling WFH membagi pegawai ke kelompok A/B yang bergiliran mingguan. Beberapa
pegawai tertentu perlu selalu WFH, tetapi tetap terhubung ke giliran kelompok
(mis. karena kondisi khusus atau peran yang mencakup dua tim). Satu kolom
`kelompok` tidak cukup.

## Keputusan

- Tambah kolom `pegawai.kelompok_kedua` (char(1), nullable) di samping `kelompok`.
- `TentukanShiftEfektifAction` menggabungkan keduanya; bila kelompok yang
  sedang WFH ada di daftar pegawai, shift efektif menjadi `JWFH`.
- Penugasan massal menerima nilai `AB` (menempatkan pegawai di A dan B),
  selain `A`, `B`, dan kosong.
- Kolom `kelompok` tetap menjadi kelompok utama agar data lama dan kode yang
  ada tidak perlu dimigrasi besar-besaran.

## Konsekuensi

- Pegawai dengan A+B memakai `JWFH` setiap minggu.
- Menugaskan ulang ke `A` atau `B` tunggal menghapus kelompok kedua —
  admin harus memilih `AB` bila ingin mempertahankannya.
- Bila nanti butuh lebih dari dua kelompok, desain ini harus diganti tabel pivot
  `pegawai_kelompok_wfh`.
