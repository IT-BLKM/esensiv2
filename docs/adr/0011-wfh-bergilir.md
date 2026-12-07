# ADR 0011: WFH bergilir per kelompok, lewat shift efektif

- **Status:** Diterima

## Konteks

Sebagian pegawai bekerja dari rumah secara bergilir. Jadwal WFH harus konsisten
dipakai oleh presensi, rekap keterlambatan, laporan, dan TUKIN.

## Keputusan

- Admin mengaktifkan rolling WFH, menentukan minggu acuan, dan menugaskan pegawai
  ke kelompok A/B.
- `TentukanShiftEfektifAction` adalah **satu-satunya** penentu shift hari itu:
  minggu giliran → `JWFH`, di luar giliran → `JK02`, dan shift yang sengaja
  diabaikan (mis. `JK03`) tidak pernah ditimpa.
- Semua fitur yang butuh jam kerja (presensi, rekap, TUKIN, laporan) memakai
  Action tersebut.

## Konsekuensi

- Aturan WFH hanya diimplementasikan sekali.
- Query langsung ke `konfigurasi_jam_kerja` di fitur lain akan menghasilkan jam
  yang berbeda dan harus dihindari.
- Menambah aturan giliran baru cukup diubah di Action + pengaturan WFH.
