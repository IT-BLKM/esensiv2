# ADR 0025: Log aktivitas pengguna terpusat

- **Status:** Diterima
- **Terkait:** [ADR-0010](0010-zona-waktu-kantor.md), [ADR-0012](0012-deployment-hostinger-scheduler-cron.md)

## Konteks

Jejak audit yang ada tersebar dan hanya mencakup domainnya masing-masing:
`presensi_koreksi_log` untuk koreksi presensi, `wfh_jadwal_log` untuk jadwal
WFH, dan `password_reset_log` untuk reset password. Tidak ada satu tempat untuk
menjawab pertanyaan seperti "siapa mengubah pengaturan ini, kapan, dari
perangkat apa?".

Aplikasi juga menangani data sensitif (presensi, pengajuan, TUKIN), sehingga
log tidak boleh menyimpan password, token, atau isi berkas. Log dibutuhkan
untuk audit operasional maupun investigasi insiden, dan harus bisa dibaca
tanpa membuka database.

## Keputusan

1. **Satu middleware lintas aplikasi** `CatatAktivitas` dipasang di grup
   middleware `web`. Setiap permintaan pengguna terautentikasi dicatat, begitu
   juga percobaan login (berhasil/gagal) dan logout. Tamu yang hanya membuka
   halaman login tidak dicatat agar log tidak banjir.
2. **Satu tabel** `log_aktivitas` menyimpan: akun pelaku (FK `user` +
   snapshot nama/role), modul, aksi, deskripsi, metode, rute, URL, IP,
   user-agent, perangkat/sistem operasi/peramban hasil deteksi, status HTTP,
   dan data masukan tersaring. Nama/role disimpan sebagai snapshot agar log
   tetap terbaca setelah akun dihapus (`nullOnDelete`).
3. **Waktu mengikuti ADR-0010:** timestamp disimpan UTC seperti tabel lain,
   lalu dikonversi ke `Asia/Jakarta` (WIB) saat ditampilkan dan saat filter
   tanggal ditafsirkan.
4. **Data masukan dibersihkan** oleh `MasukanAmanAction`: kunci yang mengandung
   password/token/secret disamarkan, berkas hanya disimpan metadatanya, data
   URI/base64 dibuang, dan string panjang dipotong.
5. **Halaman Log hanya untuk admin** (`admin.log.*`, `LogAktivitasPolicy`),
   bersifat read-only dengan filter modul/aksi/akun/perangkat/teks/tanggal.
6. **Masa simpan** dikelola `log:bersihkan` yang dijadwalkan harian pukul
   00:30 WIB. Default 365 hari lewat `LOG_SIMPAN_HARI`; nilai `0` menyimpan
   selamanya.

## Konsekuensi

- Semua fitur otomatis teraudit tanpa menambah kode log di setiap aksi.
- Setiap permintaan menambah satu insert; index `(created_at, id)` dan index
  filter menjaga halaman Log tetap cepat, dan retensi membatasi pertumbuhan.
- Halaman baca ikut tercatat (sesuai "semua aktivitas"), sehingga volume lebih
  besar daripada log khusus mutasi; filter dan retensi adalah kompensasinya.
- Aktivitas tanpa permintaan HTTP (perintah artisan, job antrean) tidak masuk
  log ini. Log domain yang sudah ada tetap dipertahankan untuk detail
  lama-baru yang lebih kaya.
- Deteksi perangkat berbasis user-agent bersifat heuristik, bukan identitas
  perangkat yang kuat.
