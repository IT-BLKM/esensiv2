# ADR 0001: Rewrite ke Laravel 13 dengan thin controller, fat action

- **Status:** Diterima
- **Berlaku sejak:** rewrite esensiv2 (2026)

## Konteks

Sistem lama `presensigps` memakai Laravel 8 dengan controller gemuk: validasi,
query, aturan cuti, dan perhitungan laporan bercampur di satu tempat. Perubahan
kecil berisiko merusak fitur lain, sulit dites, dan sulit ditinjau.

## Keputusan

Rewrite total ke Laravel 13 + PHP 8.5 dengan pola **thin controller, fat action**:

- Controller hanya menerima request, mengotorisasi, memanggil Action, dan
  mengembalikan response.
- Setiap niat bisnis menjadi satu Action di `app/Actions/<Domain>/`.
- Validasi bentuk input di FormRequest; otorisasi di Policy.
- Kode lintas fitur (ETL, hashing) di `app/Services/`.

## Konsekuensi

- Aturan bisnis bisa dites langsung tanpa HTTP (`tests/Feature/Actions/`).
- Controller tetap kecil dan mudah ditinjau.
- Jumlah file bertambah; developer harus tahu domain mana yang dituju.
  Peta domain ada di [`../arsitektur.md`](../arsitektur.md).
- Disiplin diperlukan: Action tidak boleh berubah menjadi "controller kedua"
  yang menerima Request atau mengembalikan view.
