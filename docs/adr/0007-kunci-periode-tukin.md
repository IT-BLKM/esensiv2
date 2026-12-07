# ADR 0007: Kunci periode TUKIN + koreksi ber-audit

- **Status:** Diterima

## Konteks

Perhitungan TUKIN menjadi dasar pembayaran. Bila presensi atau koreksi berubah
setelah periode dibayarkan, angka bisa berubah diam-diam dan sulit dipertanggungjawabkan.

## Keputusan

- `tukin_periode` menyimpan status kunci per tahun/bulan, lengkap dengan siapa
  mengunci/membuka dan kapan (`TukinPeriode::kunci()`, `kunciRentang()`).
- Selama periode terkunci, perubahan presensi/koreksi untuk periode itu ditolak.
- Koreksi manual disimpan di `tukin_koreksi` beserta persen, alasan, dan pembuat.
- Persentase hasil hitung dan persentase setelah koreksi dipisah
  (`totalPersen` vs `totalPersenAkhir`).

## Konsekuensi

- Angka yang sudah dibayar bisa direproduksi dan diaudit.
- Membuka kunci adalah tindakan sadar yang tercatat.
- Koreksi tidak menghapus riwayat; koreksi baru ditambahkan.
