# ADR 0006: Foto presensi di disk privat

- **Status:** Diterima

## Konteks

Foto absen adalah data pribadi. Menyimpannya di `public/` membuat siapa pun yang
tahu URL bisa mengunduhnya tanpa login.

## Keputusan

- Foto disimpan di disk `local` (di luar `public/`), dengan path terstruktur.
- Akses hanya lewat route ter-auth `PresensiFotoController` yang memeriksa Policy.
- Lampiran pengajuan mengikuti aturan yang sama.

## Konsekuensi

- Tidak bisa disajikan langsung oleh web server; harus lewat PHP (sedikit lebih
  lambat, tetapi akses bisa dikontrol).
- Backup wajib mencakup `storage/app/private/`, bukan hanya database.
- Jangan pernah menambahkan `storage/` ke `public/` atau membuat symlink publik
  untuk foto presensi.
