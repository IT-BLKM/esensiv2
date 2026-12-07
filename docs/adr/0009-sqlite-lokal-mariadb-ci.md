# ADR 0009: SQLite di lokal, MariaDB di CI

- **Status:** Diterima

## Konteks

Test lokal harus cepat dan tidak bergantung pada server database. Namun produksi
memakai MariaDB, dan beberapa bug hanya muncul di sana (foreign key, tipe kolom,
CHECK constraint, urutan).

## Keputusan

- Lokal: SQLite `:memory:` lewat `phpunit.xml` (cepat, tanpa setup).
- CI: MariaDB 11 sebagai service, dengan guard yang **gagal** bila
  `DB_CONNECTION` bukan `mysql`.
- Integration/ETL nyata diuji manual terhadap dump di MariaDB sementara.

## Konsekuensi

- Developer mendapat umpan balik cepat.
- Perbedaan antar-driver bisa lolos di lokal tetapi tertangkap CI.
- Test tidak boleh bergantung pada perilaku khas salah satu driver.
