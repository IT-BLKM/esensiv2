# ADR 0024: Mode penugasan kelompok WFH eksplisit

- **Status:** Diterima
- **Terkait:** [ADR-0015](0015-wfh-fleksibel-dan-beriwayat.md), [ADR-0022](0022-kelompok-acara-wfh.md)

## Konteks

Penugasan kelompok massal di halaman Konfigurasi semula selalu **mengganti**
seluruh kelompok pegawai terpilih dengan pilihan di form. Contoh: Budi ada di
kelompok A, lalu admin memilih Budi, mencentang kelompok acara `23Des`, dan
menekan Terapkan. Hasilnya Budi hanya di `23Des` - kelompok A hilang tanpa
peringatan. Untuk mempertahankan A, admin harus mencentang ulang A bersama
`23DES`.

Usulan alternatif: saat checkbox pegawai dipilih, pill kelompok yang sudah
dimiliki pegawai menyala otomatis, dan pill itu bisa diklik untuk menambah atau
melepas. Usulan ini ditolak karena:

- Pill kelompok mewakili **tindakan yang akan diterapkan**, bukan keadaan satu
  pegawai. Mencampur keduanya membuat arti pill berubah-ubah.
- Saat beberapa pegawai dipilih dengan kelompok berbeda, tidak jelas apakah
  pill harus menyala untuk gabungan, irisan, atau salah satu pegawai.
- Perubahan seleksi (centang, lepas centang, filter, "pilih semua yang tampil")
  harus menyinkronkan pill. Sinkronisasi diam-diam seperti itu justru berisiko
  melepas kelompok yang tadi sengaja dipilih admin.
- Sulit diuji: satu keadaan UI dipengaruhi dua sumber (kelompok pegawai dan
  pilihan admin) tanpa pemilik yang jelas.

## Keputusan

Form penugasan massal memakai **mode tindakan eksplisit**:

1. **Tambah ke kelompok** - kelompok yang sudah aktif dipertahankan, kelompok
   tujuan ditambahkan. Ini mode bawaan form.
2. **Ganti kelompok** - kelompok aktif diganti dengan pilihan tujuan; minimal
   satu kelompok tujuan wajib dipilih.
3. **Lepas semua kelompok** - semua kelompok aktif dilepas; pilihan kelompok
   diabaikan.

Permintaan tanpa `mode` dari pemanggil lama tetap dianggap `ganti`. Keanggotaan
tetap ber-riwayat: baris lama ditutup kemarin, baris baru mulai hari ini, jadi
laporan tanggal lampau tidak berubah.

## Konsekuensi

- Budi dapat ditambahkan ke `23Des` tanpa kehilangan A dan tanpa klik ulang.
- Aksi yang menghilangkan kelompok (Ganti/Lepas) bisa diberi konfirmasi dan
  tidak bisa dilakukan tanpa tujuan.
- Tidak ada perubahan otomatis dari seleksi pegawai, sehingga perilaku massal
  tetap dapat diprediksi dan diuji.
