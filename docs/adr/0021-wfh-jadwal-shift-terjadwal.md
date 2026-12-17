# ADR 0021: Jadwal WFH per tanggal tidak memaksa JK02 untuk pegawai lain

- **Status:** Diterima (melengkapi [ADR-0011](0011-wfh-bergilir.md))
- **Terkait:** [ADR-0011](0011-wfh-bergilir.md), [ADR-0015](0015-wfh-fleksibel-dan-beriwayat.md)

## Konteks

`wfh_jadwal` menyimpan WFH satu hari tertentu (mis. 23 Desember) dan
didahulukan dari rolling mingguan. Aturannya semula meniru rolling: kelompok
yang tercantum memakai `JWFH`, kelompok lain dipaksa `JK02` (Kantor).

`JK02` sebenarnya shift Jumat (`jam_pulang` 16:30), sedangkan Senin-Kamis
memakai `JK01` (pulang 16:00). Pada tanggal khusus yang jatuh Senin-Kamis,
pegawai yang tidak WFH ikut berganti shift: jam pulangnya mundur 30 menit dan
penilaian keterlambatan/pulang serta TUKIN-nya memakai jadwal yang keliru.

## Keputusan

Pada tanggal yang punya `wfh_jadwal`, hanya kelompok yang tercantum yang
memakai `JWFH`. Pegawai lain tetap memakai shift terjadwalnya; shift tidak
dipaksa `JK02`.

Rolling mingguan tetap mengikuti [ADR-0011](0011-wfh-bergilir.md): kelompok
yang sedang bergilir memakai `JWFH` pada hari pola, kelompok lain memakai
`JK02` pada hari pola itu.

## Konsekuensi

- Jam pulang pegawai yang tidak WFH tetap sesuai jadwalnya (16:00 Senin-Kamis,
  16:30 Jumat).
- `wfh_jadwal` hanya mengubah shift kelompok yang benar-benar WFH.
- Pegawai tanpa kelompok tetap memakai shift normalnya.
