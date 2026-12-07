# Panduan Testing — esensiv2

> Untuk siapa pun yang menambah fitur atau memperbaiki bug. Aturan singkatnya:
> **satu perubahan = satu test yang membuktikannya**, dan test ditulis di PR yang sama
> dengan kodenya.

---

## 1. Stack & perintah

| Alat | Versi | Peran |
|---|---|---|
| Pest | 5.x (di atas PHPUnit) | Test runner + ekspektasi |
| Laravel HTTP test | — | Request ke route, assert view/redirect/JSON |
| SQLite `:memory:` | lokal | Database test default |
| MariaDB 11 | CI | Database test yang sama dengan produksi |

```bash
vendor/bin/pest                              # seluruh test
vendor/bin/pest tests/Feature/Admin/TukinTest.php
vendor/bin/pest --filter="menghitung potongan"
php artisan test --compact                   # alternatif via artisan
php artisan test --compact tests/Feature/Admin/TukinTest.php
```

Jalankan **paling sempit** dulu saat iterasi (satu file / satu filter), lalu seluruh
suite sebelum PR.

---

## 2. Dua environment test

| | Lokal | CI |
|---|---|---|
| Driver | SQLite `:memory:` | MariaDB 11 (service) |
| Sumber | `phpunit.xml` | `env:` di `.github/workflows/ci.yml` |
| Tujuan | cepat | menangkap perbedaan nyata (FK, index, tipe kolom, CHECK) |

`phpunit.xml` menyetel `DB_CONNECTION=sqlite` dan `DB_DATABASE=:memory:`, tetapi
**environment yang sudah ada menang** — karena itu CI bisa memaksa
`DB_CONNECTION=mysql`. CI punya guard yang gagal bila test diam-diam jatuh ke sqlite.

Konsekuensi:

- Jangan menulis test yang hanya lulus di SQLite (mis. mengandalkan urutan baris
  tanpa `orderBy`, atau mengandalkan SQLite mengabaikan panjang string).
- Query mentah harus kompatibel dengan keduanya, atau diuji khusus di CI.
- Saat ragu, jalankan `vendor/bin/pest` penuh; CI adalah hakim akhir.

---

## 3. Struktur test

```
tests/
├── Feature/
│   ├── Actions/        # Action dipanggil langsung (tanpa HTTP)
│   ├── Admin/          # halaman & aksi admin
│   ├── Auth/           # login, throttle, ganti password
│   ├── Console/        # artisan command
│   ├── Http/           # Request, Middleware, route mutation
│   ├── Models/         # cast, relasi, method domain
│   ├── Pegawai/        # halaman & aksi pegawai
│   ├── Policies/       # matriks role × ability × pemilik
│   ├── Security/       # anti-regression & konfigurasi rilis
│   ├── Seeders/        # data demo / master
│   └── ImportDataLamaTest.php
└── Unit/               # logika murni tanpa database
```

**Pilih lokasi berdasarkan yang diuji, bukan yang memanggilnya:**

- Aturan bisnis → `Feature/Actions/`.
- Route, validasi, redirect, flash, view → `Feature/Admin/` atau `Feature/Pegawai/`.
- Matriks akses → `Feature/Policies/`.
- Command artisan → `Feature/Console/`.

---

## 4. Database di test

Tidak ada `RefreshDatabase` global di `tests/Pest.php`. Setiap file yang butuh
database memanggil sendiri:

```php
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);
```

Pakai `LazilyRefreshDatabase` (bukan `RefreshDatabase`) supaya migrasi hanya jalan
saat test pertama yang benar-benar menyentuh database. Test yang tidak butuh
database tetap cepat.

**Jangan** membuat test bergantung pada urutan eksekusi atau data yang tersisa dari
test lain. Setiap test menyiapkan datanya sendiri lewat factory.

---

## 5. Factory & state

Semua model inti punya factory. **Cek state yang sudah ada sebelum menulis setup manual.**

```php
// Pegawai otomatis membuat User + Departemen bila tidak diberikan.
$pegawai = Pegawai::factory()->create();

// Pengajuan
Pengajuan::factory()->pending()->create();
Pengajuan::factory()->approvedBy($admin)->create();
Pengajuan::factory()->sakit()->create();
Pengajuan::factory()->dl('setengah')->create();

// Presensi
Presensi::factory()->hadir()->create();
Presensi::factory()->cuti()->withPengajuan()->create();
Presensi::factory()->tanpaJamMasuk()->create();
```

Bila sebuah skenario sering muncul, **tambahkan state ke factory** daripada
menyalin array di banyak test.

---

## 6. Pola test per jenis

### 6.1 Action (logika bisnis)

Panggil Action langsung, tanpa HTTP. Siapkan data lewat factory.

```php
it('memotong tabungan tahun lalu lebih dulu saat menghitung sisa cuti', function () {
    $pegawai = Pegawai::factory()->create();
    SaldoCuti::factory()->create([...]);

    $hasil = app(HitungSisaCutiAction::class)($pegawai, 'C01');

    expect($hasil['totalTersedia'])->toBe(9);
});
```

Yang wajib dicakup: happy path, batas (0, maksimum, tanggal tepat di batas),
dan satu kasus gagal khusus.

### 6.2 HTTP / halaman

```php
it('menolak pegawai membuka pengajuan milik orang lain', function () {
    $pemilik = Pegawai::factory()->create();
    $lain = User::factory()->create(['role' => 'pegawai']);
    $pengajuan = Pengajuan::factory()->for($pemilik, 'pegawai')->create();

    $this->actingAs($lain)
        ->get(route('pegawai.pengajuan.show', $pengajuan))
        ->assertForbidden();
});
```

Cakup minimal: guest → redirect login, role salah → redirect dashboard,
pemilik → 200, bukan pemilik → 403.

### 6.3 Policy

Uji matriks **role × ability × kepemilikan** secara eksplisit. Jangan hanya menguji
satu kombinasi.

```php
it('hanya pemilik atau admin yang boleh melihat presensi', function () {
    // ...
    expect($policy->view($admin, $presensi))->toBeTrue()
        ->and($policy->view($pemilik, $presensi))->toBeTrue()
        ->and($policy->view($lain, $presensi))->toBeFalse();
});
```

### 6.4 FormRequest / validasi

```php
$this->actingAs($admin)
    ->post(route('admin.jam-kerja.store'), ['kode' => ''])
    ->assertSessionHasErrors(['kode', 'jam_masuk']);
```

Untuk aturan yang bergantung pada waktu, kunci waktu dulu (lihat §7).

### 6.5 Console command

```php
$this->artisan('cuti:rollover-tahunan')
    ->assertSuccessful()
    ->expectsOutputToContain('selesai');

expect(SaldoCuti::where('sumber', SaldoCuti::SUMBER_ROLLOVER)->count())->toBe(3);
```

Uji juga **idempotensi**: jalankan dua kali, hasil kedua tidak menggandakan data.

### 6.6 ETL

Test ETL memakai dump mini dari helper `sqlDumpLama()` di `tests/Pest.php` dan
`tulisDumpLama()` yang menulis ke **luar repo** (guard ETL menolak path di dalam
repo). Jangan pernah memakai dump asli di test.

### 6.7 Security regression

`tests/Feature/Security/AntiRegressionTest.php` dan `ReleaseConfigTest.php` menjaga
aturan yang mudah rusak tanpa sadar (mis. `APP_DEBUG=false` di produksi, tidak ada
route mutasi yang terbuka tanpa auth). Bila mengubah route atau config produksi,
jalankan file ini.

---

## 7. Waktu, zona waktu, dan storage

- **Kunci waktu** dengan `travelTo`, memakai zona kantor:

  ```php
  $this->travelTo(CarbonImmutable::parse('2026-11-25 09:00:00', 'Asia/Jakarta'));
  ```

  Tanpa ini, test yang bergantung pada "hari ini", minggu, atau tahun akan gagal
  setelah tanggal berubah.

- Aplikasi berjalan **UTC**; tanggal absensi memakai `config('presensi.zona_waktu')`.
  Saat menulis test, pikirkan tanggal dalam zona kantor, bukan zona server.

- **Storage**: jangan biarkan file benar-benar ditulis ke disk. Pakai
  `Storage::fake('local')` (foto presensi) atau `Storage::fake('public')` (foto
  pegawai), lalu assert keberadaan file:

  ```php
  Storage::disk('local')->assertExists('presensi/2026/11/foto.jpg');
  ```

- **Vite**: halaman Blade yang memakai `@vite` perlu `$this->withoutVite()`.

- **PHPUnit menurunkan biaya hash** (`ARGON_MEMORY=8192`, `ARGON_TIME=1`,
  `BCRYPT_ROUNDS=4`) agar test cepat. Jangan meng-hardcode parameter hash di test.

---

## 8. Checklist test untuk satu fitur baru

- [ ] Happy path menyimpan/mengubah data (assert baris + flash/JSON).
- [ ] Validasi: field wajib, format salah, nilai lintas field.
- [ ] Guest ditolak (redirect login).
- [ ] Role yang salah ditolak.
- [ ] Pemilik data boleh, bukan pemilik ditolak (403).
- [ ] Kasus gagal khusus (stok habis, periode terkunci, bentrok jadwal, dll).
- [ ] Idempotensi bila ada command/ETL/rollover.
- [ ] Tidak bergantung pada waktu nyata atau urutan test.

---

## 9. Jebakan yang sering muncul

| Jebakan | Akibat | Solusi |
|---|---|---|
| Lupa `uses(LazilyRefreshDatabase::class)` | `no such table` atau data bocor antar test | Tambahkan di file test |
| Mengandalkan "hari ini" | Test hijau hari ini, merah bulan depan | `travelTo` tanggal tetap |
| Menulis file sungguhan | Sampah di `storage/` dan test lambat | `Storage::fake()` |
| Menguji hanya satu role | Celah IDOR lolos | Matriks role × pemilik |
| Test bergantung urutan | Gagal acak | Data dibuat di tiap test |
| Query khusus SQLite | Hijau lokal, merah CI | Uji juga di CI / hindari fitur khas |
| Assert teks yang berubah | Test rapuh | Assert route/atribut/data, bukan kalimat panjang |

---

## 10. Coverage

Belum ada driver coverage (Xdebug/PCOV) di project ini, jadi persentase coverage
tidak bisa diukur. Sebagai gantinya, gunakan checklist §8 dan pastikan setiap
cabang penting punya test.
