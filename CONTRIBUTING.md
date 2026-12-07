# Kontribusi — esensiv2

Aturan kerja tim (branch, commit, pull request) ada di
[`docs/panduan-kolaborasi.md`](docs/panduan-kolaborasi.md); peta domain ada di
[`docs/arsitektur.md`](docs/arsitektur.md); konvensi tampilan ada di
[`docs/konvensi-ui.md`](docs/konvensi-ui.md); cara menulis test ada di
[`docs/testing.md`](docs/testing.md).

File ini mencatat **pola kode yang dipakai ulang** dan konvensi yang harus diikuti
agar kode baru terasa seperti kode lama.

---

## 1. Prinsip

1. **Thin controller, fat action** — controller tidak berisi aturan bisnis.
2. **Satu Action = satu niat bisnis** yang bisa dites langsung.
3. **Validasi bentuk di FormRequest; otorisasi di Policy.**
4. **Ikuti pola yang sudah ada** sebelum mengarang gaya baru. Cari contoh di
   `app/Actions/`, `app/Http/Requests/`, dan test yang berpasangan.

---

## 2. Penamaan

| Hal | Aturan | Contoh |
|---|---|---|
| Action | Kata kerja + domain + `Action` | `CreatePengajuanAction`, `HitungSisaCutiAction` |
| Service | Nama benda + `Service`/tanpa suffix | `DumpReader`, `LegacyAwareHasher` |
| FormRequest | `Store`/`Update` + model + `Request` | `StorePengajuanRequest` |
| Policy | Model + `Policy` | `PengajuanPolicy` |
| Route name | `area.menu.aksi` | `admin.tukin.index`, `pegawai.pengajuan.store` |
| Method/boolean | Kata kerja/`is`/`has` yang jelas | `isRegisteredForDiscount`, `adalahCutiSakit` |
| Test | Kalimat perilaku | `it('menolak pengajuan yang tumpang tindih')` |

Gunakan Bahasa Indonesia untuk nama domain yang memang istilah aplikasi
(`Pegawai`, `Pengajuan`, `SaldoCuti`, `Tukin`) dan Bahasa Inggris untuk istilah
teknis umum (`Action`, `Request`, `Policy`, `Factory`).

---

## 3. Action

- Satu class di `app/Actions/<Domain>/`, satu tanggung jawab.
- Dependensi disuntikkan lewat constructor (container), bukan `app()` di dalam method.
- Boleh `__invoke()` untuk Action satu operasi, atau method bernama jelas.
- Mutasi yang menyentuh lebih dari satu tabel → `DB::transaction`.
- Kembalikan data terstruktur (model, array hasil), bukan view/response.
- Tulis docblock yang menjelaskan **aturan bisnis**, bukan sekadar mengulang kode.

```php
final class ApprovePengajuanAction
{
    public function __construct(
        private readonly DaftarHariKerjaAction $daftarHariKerja,
    ) {}

    public function __invoke(Pengajuan $pengajuan, User $aktor, ?string $catatan = null): array
    {
        // transaksi + lockForUpdate + aturan bisnis
    }
}
```

---

## 4. Service

`app/Services/` hanya untuk kode yang **tidak dimiliki satu domain**:

- `Etl/DumpReader` — membaca dump SQL.
- `Etl/ImportReport` — menyusun laporan impor.
- `Hashing/LegacyAwareHasher` — verifikasi Argon2id + bcrypt lama.

Bila logikanya milik satu domain (cuti, presensi, TUKIN), taruh di Action.

---

## 5. FormRequest

- Semua validasi input ada di sini; **tidak ada** `$request->validate()` di controller.
- `authorize()` boleh dipakai untuk cek awal, tetapi keputusan akhir tetap di Policy/Action.
- Aturan `unique` saat update wajib `->ignore($model->id)`.
- Validasi lintas field (`after_or_equal`) juga di sini.
- Pesan error kustom bila perlu (`messages()`), jangan mengandalkan teks default yang membingungkan.

---

## 6. Policy

- Satu Policy per model/subjek di `app/Policies/`.
- Ability standar: `viewAny`, `view`, `create`, `update`, `delete`.
- Bedakan role **dan** kepemilikan (anti-IDOR):

```php
public function view(User $user, Presensi $presensi): bool
{
    return $user->role === 'admin' || $presensi->id_pegawai === $user->pegawai?->id;
}
```

- Policy dipanggil lewat `$this->authorize(...)` di controller atau
  `Gate::authorize(...)` di Action.
- `PegawaiPolicy` didaftarkan manual di `AppServiceProvider` karena dipakai juga
  sebagai subjek laporan; Policy lain ditemukan otomatis berdasarkan nama.

---

## 7. Model

- Ikuti `docs/database-design.md`; jangan menebak nama kolom.
- Tabel dengan nama lama memakai `protected $table` eksplisit.
- Cast didefinisikan di `casts()` (bukan `$casts` lama): tanggal, boolean, enum.
- Relasi diberi nama domain (`pegawai()`, `pengajuan()`, `saldoCuti()`).
- Aturan yang menempel pada data (mutex, konstanta sumber) boleh menjadi method
  statis model, mis. `TukinPeriode::kunci()` / `SaldoCuti::SUMBER_ROLLOVER`.
- Tambahkan factory untuk setiap model baru, beserta state yang sering dipakai.

---

## 8. Route

- Semua route web di `routes/web.php`, dikelompokkan per area dan middleware.
- Mutasi **tidak pernah** lewat `GET`.
- Pakai named route + model binding; jangan `{nip}`/`{kode}` untuk lookup baru.
- Paksa nama parameter resource bila `Str::singular` mengubah kata Indonesia
  (`departemen` → `departeman`).
- Route admin/master data: `role:admin`. Panel persetujuan: `role:admin,ketua`.
- Area pegawai tidak memakai `role` untuk data pribadi; batasi lewat Policy.

---

## 9. Blade & UI

- Gunakan komponen `x-*` yang sudah ada (`x-card`, `x-table`, `x-input`, `x-button`, layout).
- Tanpa hex literal dan tanpa `dark:`; warna dari tema.
- Logika tampilan boleh di view; **aturan bisnis tidak**.
- Halaman referensi komponen: `/dev/komponen` (lingkungan lokal).
- Detail: [`docs/konvensi-ui.md`](docs/konvensi-ui.md).

---

## 10. Test

- Tulis test di PR yang sama dengan kodenya.
- Ikuti [`docs/testing.md`](docs/testing.md): lokasi file berdasarkan yang diuji,
  `LazilyRefreshDatabase`, factory + state, kunci waktu dengan `travelTo`.
- Minimal untuk fitur baru: happy path, validasi, guest/role, pemilik vs bukan
  pemilik, dan satu kasus gagal khusus.
- Command/ETL/rollover wajib diuji **idempotensi**-nya.

```bash
vendor/bin/pest tests/Feature/Admin/TukinTest.php
vendor/bin/pest --filter="menghitung potongan"
```

---

## 11. Command & scheduler

- Command baru: `php artisan make:command NamaCommand`.
- Jadwal di `routes/console.php` dengan `Schedule::command(...)`.
- Command yang mengubah data **wajib idempotent** dan punya test di
  `tests/Feature/Console/`.
- Jangan memakai `schedule:work` di shared hosting; cukup `schedule:run` tiap menit.

---

## 12. Checklist sebelum membuka PR

- [ ] Branch dari `main` terbaru, nama sesuai konvensi.
- [ ] Test baru/berubah menutupi perubahan.
- [ ] `vendor/bin/pint --dirty --format agent`
- [ ] `vendor/bin/phpstan analyse --no-progress --memory-limit=1G`
- [ ] `php artisan test --compact`
- [ ] `npm run build` bila asset/JS berubah.
- [ ] Dokumentasi terkait diperbarui (arsitektur/testing/env/ADR/database-design).
- [ ] Tidak ada dump SQL, `.env`, foto, atau data pribadi yang ikut ter-commit.
- [ ] Deskripsi PR: masalah, solusi, cara verifikasi, screenshot bila UI berubah.

---

## 13. Pola CRUD (ditetapkan di issue #25 — Departemen)

Departemen (#25) dan Jam Kerja (#26) adalah contohnya. CRUD berikutnya menyalin bentuknya, bukan mengarang gaya baru.

| Lapisan | Lokasi | Aturan |
|---|---|---|
| Route | `routes/web.php`, grup `admin` | `Route::resource(...)->except('show')`; mutasi tidak pernah lewat `GET`. Paksa nama parameter bila `Str::singular` mengubah kata Indonesia (`departemen` → `departeman`) supaya cocok dengan argumen controller |
| Otorisasi | `app/Policies/DepartemenPolicy.php` | policy dipanggil lewat `$this->authorize(...)` di tiap aksi controller; middleware `role:admin` tetap jadi lapisan pertama |
| Validasi | `app/Http/Requests/Store…Request.php` dan `Update…Request.php` | tidak ada `$request->validate()` di controller; aturan `unique` saat update wajib `->ignore($model->id)` |
| Logika | `app/Actions/Departemen/*.php` | satu Action per operasi (`Cari`, `Create`, `Update`, `Delete`) yang disuntikkan ke controller; controller hanya meneruskan data |
| Tampilan | `resources/views/admin/departemen/{index,create,edit}.blade.php` | `x-layouts.admin`, `x-card`, `x-table`, `x-input`, `x-button`, dan `route()`; tanpa hex literal dan tanpa `dark:` |
| Pesan | flash `success` / `error` | layout admin menampilkan `success`, `warning`, `error`; `error` dipakai untuk aksi yang ditolak |

Alur controller tipis:

```text
FormRequest → Action → redirect()->route('admin.<menu>.index')->with('success'|'error', ...)
```

Halaman `index` menerima kata kunci `?q=` lalu menyerahkannya ke Action `Cari…`; Action itulah yang
menentukan filter dan urutan, bukan view atau controller.

**Jaga data.** Cek FK sebelum menghapus. `DeleteDepartemenAction` menolak departemen yang masih
dipakai pegawai (`cascadeOnDelete`); `DeleteJamKerjaAction` menolak jam kerja yang masih dipakai
konfigurasi (`cascadeOnDelete`) atau presensi (`nullOnDelete`). Aksi yang ditolak mengirim flash `error`.

**Validasi lintas field** tetap di FormRequest: `after_or_equal` berantai dipakai Jam Kerja untuk
`awal_masuk ≤ jam_masuk ≤ akhir_masuk ≤ jam_pulang`. Saat update, `kode` sendiri tidak boleh dianggap
duplikat — selalu pakai `Rule::unique(...)->ignore($model->id)`.

**Test minimal tiap CRUD:** create sukses (assert baris tersimpan + flash), validasi error (assert
session errors), akses guest/pegawai ditolak, dan satu kasus gagal khusus (misal hapus data yang
masih dipakai). Contoh lengkap: `tests/Feature/Admin/DepartemenCrudTest.php` dan
`tests/Feature/Admin/JamKerjaCrudTest.php`.
