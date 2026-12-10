# ADR 0020: Satu shift per hari per pegawai

- **Status:** Diterima (batasan domain)
- **Terkait:** [ADR-0017](0017-shift-malam.md)

## Konteks

Pertanyaan yang muncul: bagaimana bila satu pegawai punya lebih dari satu shift
pada hari yang sama? Model sekarang mengasumsikan satu shift per hari:
`konfigurasi_jam_kerja` unik per `(id_pegawai, hari)`, dan `presensi` unik per
`(tgl_presensi, id_pegawai)`.

## Keputusan

Batasan ini **dipertahankan**. Tidak ada usaha untuk mendukung dua shift dalam
satu hari pada rilis ini.

Alasannya: mengubahnya bukan penambahan kecil. Identitas baris presensi, hitung
hari kerja cuti, `HitungHariTanpaPresensiAction`, matriks laporan, dan agregasi
TUKIN semuanya mengasumsikan satu baris per pegawai per hari. Mendukungnya
memerlukan desain baru (mis. `presensi` per shift + tabel agregat harian) dan
migrasi data, bukan sekadar melonggarkan unique index.

## Konsekuensi

- Shift malam lintas tengah malam **tetap didukung** karena masih satu shift
  per hari (tanggal presensi = tanggal masuk).
- Pembagian shift ganda, shift pecah, atau dua penugasan berbeda di hari yang
  sama harus diselesaikan sebagai proyek terpisah dengan ADR baru.
