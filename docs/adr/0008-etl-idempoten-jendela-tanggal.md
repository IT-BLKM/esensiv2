# ADR 0008: ETL idempoten dengan jendela tanggal

- **Status:** Diterima

## Konteks

Data lama `presensigps` berisi puluhan ribu baris kotor (duplikat, tanggal tidak
valid, NIP asing). Impor tidak boleh merusak data master yang sudah dibuat ulang
di database baru, dan harus aman dijalankan ulang bila gagal di tengah.

## Keputusan

- Impor memakai **business key + upsert/firstOrCreate**, sehingga run ulang tidak
  menggandakan data.
- Master yang sudah ada **tidak ditimpa**; nama pegawai hasil perbaikan user
  dipertahankan.
- Presensi dan pengajuan dibatasi **jendela tanggal** (`--since`, `--until`);
  pengajuan memakai aturan tumpang tindih agar presensi di dalam jendela tetap
  tertaut.
- Baris kotor dibuang dengan alasan yang tercatat di laporan dan log.
- Dump wajib berada **di luar repo**.
- Selalu `--dry-run` dulu; jendela dan jumlah baris dicocokkan sebelum eksekusi.

## Konsekuensi

- Impor bisa diulang dengan aman dan diverifikasi lewat run kedua (0 baris baru).
- Data di luar jendela tidak masuk; bila dibutuhkan, jalankan ulang dengan jendela
  lain.
- Perubahan skema baru pada database target harus dimigrasikan dulu sebelum ETL.
- Detail operasional: [`../etl-runbook.md`](../etl-runbook.md).
