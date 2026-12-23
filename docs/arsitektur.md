# Arsitektur & Peta Domain — esensiv2

> Dokumen ini menjawab: **"aplikasi ini tersusun bagaimana, dan di mana saya harus
> menaruh perubahan?"** Untuk skema tabel lihat [`database-design.md`](database-design.md);
> untuk gaya kode lihat [`../CONTRIBUTING.md`](../CONTRIBUTING.md); untuk konvensi tampilan
> lihat [`konvensi-ui.md`](konvensi-ui.md).

---

## 1. Prinsip

1. **Thin controller, fat action.** Controller hanya menerima request, memanggil
   Action, lalu mengembalikan response. Tidak ada aturan bisnis di controller.
2. **Satu Action = satu niat bisnis.** `StorePresensiAction`, `ApprovePengajuanAction`,
   `HitungSisaCutiAction` — nama Action menjelaskan pekerjaannya.
3. **Validasi bentuk input di FormRequest; validasi yang butuh data di Action.**
   Contoh: `required|date` di FormRequest, sedangkan "sisa cuti cukup?" dicek di Action.
4. **Otorisasi di Policy**, bukan `if` manual di controller. Route hanya memasang
   middleware `role` sebagai lapisan pertama.
5. **Server adalah sumber kebenaran.** ID pegawai, status approval, dan jam presensi
   tidak pernah dipercaya dari klien.
6. **`presensi` adalah catatan kejadian.** Pemakaian cuti diturunkan dari baris presensi,
   bukan dikurangi manual dari saldo.

---

## 2. Lapisan aplikasi

```
HTTP request
   │
   ▼
routes/web.php ──► middleware web (sesi, CSRF, CatatAktivitas)
   │               ──► route middleware (auth, role:admin|pegawai|ketua, throttle:login)
   │
   ▼
Controller (tipis) ──► FormRequest (validasi bentuk)
   │                     Policy (authorize)
   ▼
Action (logika bisnis, transaksi, pemanggilan Action lain)
   │
   ├──► Service (lintas fitur: ETL, hashing)
   ├──► Model / Eloquent
   └──► config (presensi, tunjangan, hashing)
   │
   ▼
Blade view / JSON / PDF / Excel
```

| Folder | Isi | Contoh |
|---|---|---|
| `app/Actions/<Domain>/` | Logika bisnis per domain | `Presensi/StorePresensiAction` |
| `app/Services/` | Kode lintas fitur yang bukan domain | `Etl/DumpReader`, `Hashing/LegacyAwareHasher` |
| `app/Http/Controllers/` | Controller tipis | `Admin/TukinController` |
| `app/Http/Requests/` | Semua validasi input | `StorePengajuanRequest` |
| `app/Http/Middleware/` | Middleware lintas permintaan | `RoleMiddleware`, `CatatAktivitas` |
| `app/Policies/` | Otorisasi per model/subjek | `PengajuanPolicy` |
| `app/Models/` | Eloquent + aturan yang menempel di data | `TukinPeriode::kunci()` |
| `resources/views/` | Blade per area (`admin/`, `pegawai/`, komponen `x-`) | `admin/tukin-pdf-pegawai.blade.php` |
| `routes/` | `web.php` + `console.php` (scheduler) | `Schedule::command('cuti:rollover-tahunan')` |

### 2.1 Frontend & PWA

- Semua halaman server-rendered Blade + Tailwind 4; asset dibangun Vite.
- `resources/js/pwa.js` mendaftarkan `public/sw.js` dan mengatur tombol **Pasang aplikasi**.
- `public/site.webmanifest` + ikon `android-chrome-*` membuat aplikasi bisa dipasang di HP.
- `resources/views/components/pwa-head.blade.php` memuat meta PWA (manifest, `theme-color`,
  meta iOS) untuk semua layout.
- Service worker hanya meng-cache **aset publik** (`/build/`, `/images/`, ikon) dan
  `offline.html`. **Halaman ter-auth, foto presensi, dan lampiran tidak pernah di-cache.**

### 2.2 Log aktivitas

`CatatAktivitas` (grup middleware `web`) menulis satu baris `log_aktivitas` untuk
setiap permintaan pengguna yang login, ditambah percobaan login (berhasil/gagal)
dan logout. Baris menyimpan akun (FK + snapshot nama/role), modul/aksi/deskripsi,
metode/rute/URL, IP, perangkat/OS/peramban dari user-agent, status HTTP, dan data
masukan yang sudah dibersihkan `MasukanAmanAction`. Timestamp disimpan UTC lalu
ditampilkan dalam WIB.

Halaman **Log** (`admin.log.*`) hanya untuk admin dan read-only, dengan filter
modul/aksi/akun/perangkat/teks/tanggal. Retensi dikelola `log:bersihkan`
(harian 00:30 WIB; default 365 hari lewat `LOG_SIMPAN_HARI`, `0` = selamanya).
Keputusan lengkap ada di [ADR-0025](adr/0025-log-aktivitas.md).

---

## 3. Identitas, role, dan login

- **Satu guard `web`**, satu halaman login. Identitas login boleh **email atau NIP**
  (`AuthController::cariPengguna`).
- `user` adalah akun login; `pegawai` adalah data kepegawaian. Relasinya
  `user 1 ── 1 pegawai` lewat `pegawai.user_id`. Akun boleh ada tanpa data pegawai
  (dipakai untuk akun uji), dan admin boleh punya data pegawai.
- **Tiga role** di `user.role`: `admin`, `pegawai`, `ketua`.
  - `admin` → seluruh route `admin/*` (master data, TUKIN, konfigurasi) + panel persetujuan.
  - `ketua` → **pegawai dengan tambahan hak menyetujui**; hanya route panel persetujuan
    dan dashboard admin yang dibuka (`role:admin,ketua`).
  - `pegawai` → area pegawai; akses data dibatasi Policy ke miliknya sendiri.
- Middleware `role` (`RoleMiddleware`) mengarahkan pengguna yang salah role ke
  dashboard sesuai role-nya, bukan 403 mentah.
- Login memakai throttle ganda: 5/menit per identitas+IP dan 10/menit per IP
  (`AppServiceProvider`). Hash: Argon2id, dengan verifikasi bcrypt lama + rehash saat login
  (lihat `docs/adr/0003-*`).

> Menambah role baru = ubah `RoleMiddleware`, route group, Policy, dan seeder user.
> Tidak ada tabel role terpisah.

---

## 4. Domain Presensi

**Jalur masuk:**

```
POST /presensi  →  StorePresensiController
                      → StorePresensiAction
                           ├─ TentukanShiftEfektifAction      (shift hari itu, termasuk WFH)
                           ├─ AmbilLokasiKantorAction         (koordinat + radius dari pengaturan/config)
                           ├─ validasi radius (Haversine)
                           ├─ baca & simpan foto ke disk privat
                           ├─ CariPengajuanDlHariIniAction    (dinas luar menyesuaikan jam)
                           ├─ HitungMenitTerlambatAction
                           └─ HitungPenggantianKeterlambatanAction
```

Aturan penting:

- Satu baris per pegawai per tanggal (`UNIQUE(tgl_presensi, id_pegawai)`).
- Alur **masuk → pulang** ditangani satu Action; baris yang sama di-update saat pulang.
- Shift **selalu** diambil lewat `TentukanShiftEfektifAction`. Jangan membaca
  `konfigurasi_jam_kerja` langsung di fitur lain, karena shift efektif bisa berubah
  karena WFH atau shift yang diabaikan.
- Foto disimpan di disk privat (`storage/app/private/...`) dan hanya disajikan lewat
  route ter-auth `PresensiFotoController`.
- Keterlambatan dibandingkan dengan `jam_masuk` shift hari itu, bukan jam hardcode.
- Semua konversi durasi ke menit membuang detik: `07:30:56` masih `07:30`
  (tidak terlambat) dan `08:01:00` baru masuk menit ke-31.
- Batas akhir absen pulang = target pulang + 60 menit, diperpanjang oleh jam
  terakhir absen pulang yang diatur admin (`pengaturan.batas_akhir_pulang`,
  HH:MM). Absen pulang setelah target + 1 jam tetap tidak dinilai PSW4 selama
  belum melewati batas itu; batas mengikuti tanggal jam pulang shift (H+1 untuk
  shift malam). Nilai admin tidak pernah mempersempit batas dasar.
- Radius absen divalidasi terhadap **salah satu** baris `lokasi_kantor`; halaman
  presensi menampilkan peta/indikator dari lokasi terdekat.
- Zona waktu tanggal absensi = `config('presensi.zona_waktu')` (Asia/Jakarta), sementara
  aplikasi berjalan UTC; waktu audit seperti riwayat koreksi presensi dikonversi
  ke zona waktu kantor saat ditampilkan.
- **Absen pulang ulang** (ADR-0026): bila penggantian keterlambatan belum terpenuhi dan
  periode TUKIN belum dikunci, pegawai dapat mengirim `keluar` lagi pada hari yang sama
  dengan waktu lebih lambat. `StorePresensiAction` mengganti `jam_keluar`, `foto_keluar`,
  dan `koordinat_keluar` (foto lama dihapus), lalu menghitung ulang snapshot
  `penggantian_keterlambatan` dari baris presensi. Halaman menampilkan mode
  `keluar-ulang` lewat `?absen_pulang_ulang=1`; server tetap memeriksa semua syarat.

**Membaca presensi:** `CariHistoriPresensiAction` (histori pegawai),
`CariMonitoringKehadiranAction` (monitoring admin), `CariPresensiAction` (detail).
Semua perhitungan menit memakai Action yang sama dengan laporan agar angka konsisten.

**Koreksi manual admin** ada di area tersembunyi `/admin/presensi-koreksi` (dibuka
`Ctrl+Alt+K` atau URL langsung), dijaga password akun admin yang diminta ulang dan
setiap perubahan dicatat di `presensi_koreksi_log`. Area ini tidak ditautkan di menu.

---

## 5. Jadwal & WFH bergilir

- Master shift: `jam_kerja`. Penugasan per pegawai per hari: `konfigurasi_jam_kerja`
  (unik per `nip`/`id_pegawai` + `hari`).
- Hari libur nasional: `hari_libur`; dipakai `DaftarHariKerjaAction` dan rekap.
- **WFH bergilir** (`app/Actions/Wfh/`): daftar kelompok diatur admin (bebas, urutan
  menentukan giliran), pegawai boleh berada di beberapa kelompok, dan tiap kelompok
  punya pola hari WFH opsional. Pada minggu giliran, shift efektif menjadi `JWFH`
  hanya pada hari yang masuk pola (kosong = semua hari kerja); pada hari pola itu
  kelompok lain memakai `JK02`, sedangkan hari di luar pola memakai jadwal normal
  pegawai. Shift yang sengaja diabaikan (mis. `JK03`) tidak pernah ditimpa, dan
  shift pengganti hanya dipakai bila jamnya kompatibel dengan shift pegawai
  (bukan lintas hari, tidak membuka absen lebih lambat, tidak memotong jam
  pulang) - lihat ADR-0023. Keputusan WFH tetap dipakai untuk validasi radius,
  dan jam pulang WFH mengikuti shift terjadwal hari itu (16:00 Senin-Kamis,
  16:30 Jumat).
- **Riwayat berlaku**: keanggotaan kelompok disimpan ber-tanggal
  (`pegawai_wfh_kelompok`) dan konfigurasi disimpan di `wfh_konfigurasi_histori`,
  sehingga perubahan hari ini tidak mengubah laporan lampau.
- **Jadwal per tanggal** (`wfh_jadwal`): untuk WFH satu hari tertentu (mis. 23 Des
  dan 4 Jan), admin menyimpan tanggal + kelompok. Jadwal ini didahulukan dari
  rolling mingguan dan tetap berlaku walau rolling mati: kelompok tercantum
  memakai `JWFH`, sedangkan pegawai lain tetap memakai shift terjadwalnya.
  Setiap perubahan jadwal dicatat di `wfh_jadwal_log`; mengubah tanggal lampau
  memberi peringatan karena rekap dan TUKIN tanggal itu ikut berubah.
- Pengaturan dibaca lewat `AmbilPengaturanWfhAction` dan ditulis lewat
  `SimpanPengaturanWfhAction` / `SimpanPolaWfhAction` / `SimpanJadwalWfhAction`.

---

## 6. Pengajuan & Cuti

```
Pegawai                              Admin / Ketua
  CreatePengajuanAction                ApprovePengajuanAction
  UpdatePengajuanAction                RejectPengajuanAction
  Cancel (batalkan pending)            TangguhkanPengajuanAction
                                       BatalkanTangguhanPengajuanAction
```

**Siklus status** (`pengajuan.status`): `pending` → `approved` / `rejected`;
`approved` → `ditangguhkan` → `approved` lagi bila dikembalikan.

Aturan yang wajib dipahami sebelum mengubah alur ini:

1. **Approve membuat baris presensi hanya untuk hari kerja** (bukan Sabtu/Minggu,
   bukan hari tanpa shift). Karena itu pemakaian cuti dihitung dari `presensi`.
2. **`saldo_cuti` tidak diubah saat approve.** Approve hanya membuat presensi;
   konsumsi diturunkan saat menghitung sisa.
3. **C03 (Alasan Penting) dipecah saat approve** bila melebihi `maks_hari`: hari
   pertama menempel di C03, sisanya menjadi pengajuan C01 internal berstatus approved.
4. **DL setengah hari** (`mode_dl`) menyesuaikan jam presensi hari itu.
5. **Tangguhkan** menghapus presensi hasil pengajuan, menandai pengajuan
   `ditangguhkan`, dan menyinkronkan `saldo_cuti` berflag `ditangguhkan` +
   rollover tahun berjalan lewat `SinkronSaldoDitangguhkanAction`.
6. Semua aksi approve/reject/tangguhkan berjalan dalam **transaksi** dan mengunci
   baris (`lockForUpdate`) agar dua approver tidak balapan.

**Perhitungan sisa cuti** (`app/Actions/Cuti/`):

```
HitungSisaCutiAction              ← satu pintu untuk semua jenis cuti
   ├─ HitungPemakaianCutiAction   ← baca pemakaian dari presensi
   └─ HitungSisaTahunanAction     ← C01: kuota + tabungan FIFO − pemakaian
         └─ dipakai juga oleh RolloverSaldoCutiAction
SimpanSaldoAwalCutiAction         ← input saldo awal admin (halaman /admin/saldo-cuti)
SinkronSaldoDitangguhkanAction    ← penangguhan / pengembalian
```

Tabungan C01 disimpan di `saldo_cuti` per `tahun_sumber` (Y-1, Y-2), dibatasi
`cuti.maks_bawa`, dengan baris `ditangguhkan` yang dibawa penuh. Pemakaian membebani
tabungan **FIFO** (paling lama dulu) baru kuota tahun berjalan. Detail angka ada di
docblock masing-masing Action dan `database-design.md` aturan #4–#7.

Di UI, tahun cuti ditampilkan relatif lewat komponen `x-tahun-cuti`: **N** untuk tahun
berjalan, **N-1** dan **N-2** untuk tabungan dua tahun sebelumnya. Tahun aslinya tetap
ada di atribut `title`.

---

## 7. Laporan & monitoring

`app/Actions/Laporan/` memisahkan **ambil data**, **hitung**, **render**:

- `LaporanBulananAction` / `LaporanSemuaPegawaiAction` / `RekapKehadiranAction` →
  menyusun baris + rekap.
- `KlasifikasiHariPresensiAction`, `KeteranganPresensiAction`,
  `HitungHariTanpaPresensiAction` → menentukan status tiap hari.
- `CetakPdfLaporanAction`, `RenderPdfAction`, `TulisExcelLaporanAction` → output.
- `HitungPotonganTunjanganKinerjaAction`, `HitungPotonganCutiSakitAction` →
  bahan TUKIN.

Export tidak boleh memuat logika hitung sendiri; ia memakai hasil Action yang sama
dengan halaman web agar angka PDF/Excel identik dengan layar.

---

## 8. TUKIN

```
HitungPotonganTunjanganKinerjaAction   ← TL/PSW/cuti sakit → persen
HitungPotonganCutiSakitAction         ← potongan cuti sakit
LengkapiTukinAction                  ← koreksi manual + nominal rupiah
TukinPeriode::kunci()/kunciRentang()  ← kunci periode payroll (mutex)
TukinKoreksi                          ← koreksi ber-audit (siapa, kenapa, berapa)
```

- Persentase mengikuti `config/tunjangan.php` (Lampiran Permenkes 41/2022).
- Nominal per jabatan ada di `tunjangan_tingkat` / `tukin_nominal`.
- **Periode terkunci tidak boleh diubah** oleh koreksi atau perhitungan; kunci
  memakai baris `tukin_periode` sebagai mutex (`kunciRentang` untuk rentang).
- Setiap koreksi menyimpan pembuat dan alasan → bisa diaudit.
- Slip & berita acara dirender lewat Action PDF yang sama dengan laporan.

---

## 9. ETL data lama

`presensi:import-lama` → `ImportDataLamaAction`:

```
DumpReader (Services/Etl)  → baca dump SQL ke array per tabel
ImportDataLamaAction      → bersihkan, cocokkan NIP, upsert master,
                            impor pengajuan & presensi dalam jendela,
                            init saldo cuti, tulis laporan
ImportReport              → ringkasan dry-run (baris baru, baris dibuang,
                            jendela, target saldo)
```

Prinsip: **idempoten** (business key + upsert), **jendela tanggal** untuk
presensi/pengajuan, master yang sudah ada **tidak ditimpa**, dan dump harus berada
**di luar repo**. Runbook lengkap: [`etl-runbook.md`](etl-runbook.md).

---

## 10. Peta model inti

```
User 1 ── 1 Pegawai
Pegawai 1 ── N Presensi
Pegawai 1 ── N Pengajuan
Pegawai 1 ── N SaldoCuti
Departemen 1 ── N Pegawai
JamKerja 1 ── N KonfigurasiJamKerja (per pegawai per hari)
Cuti 1 ── N Pengajuan
Cuti 1 ── N SaldoCuti
Pengajuan 1 ── N Presensi            (presensi.id_pengajuan, opsional)
Pengajuan 1 ── N Pengajuan          (induk → anak, pemecahan C03)
TukinPeriode ── dikunci/dibuka oleh User
```

Detail kolom dan index: [`database-design.md`](database-design.md).

---

## 11. Aturan lintas domain (jangan dilanggar)

1. Jangan query `konfigurasi_jam_kerja` langsung untuk menentukan shift → pakai
   `TentukanShiftEfektifAction`.
2. Jangan mengurangi `saldo_cuti` saat approve → konsumsi diturunkan dari presensi.
3. Jangan menimpa baris `saldo_cuti` bersumber `admin`/`etl`/`manual` dari kode sistem;
   hanya `rollover`/`ditangguhkan` yang dikelola otomatis.
4. Jangan mempercayai `id_pegawai`, `status`, atau jam dari request.
5. Jangan menaruh validasi bentuk di controller → FormRequest.
6. Jangan menaruh aturan bisnis di Blade → Action.
7. Semua tanggal absensi memakai zona waktu kantor, bukan `now()` UTC mentah.
8. Semua mutasi yang menyentuh lebih dari satu tabel dibungkus transaksi.
9. Pegawai nonaktif (`pegawai.aktif = false`) tidak ikut rekap/laporan; query
   laporan wajib memakai scope `Pegawai::aktif()`.
10. Jangan menulis password, token, atau isi berkas ke log; data masukan yang
    dicatat wajib lewat `MasukanAmanAction`.

---

## 12. Menambah fitur end-to-end

Contoh menambah "izin keluar kantor":

1. **Desain data** — tambahkan tabel/kolom di `database-design.md` dulu, lalu migration.
2. **Model + factory** (`php artisan make:model ... -mf`), relasi dan cast.
3. **Action** di `app/Actions/<Domain>/` untuk create/update/delete/hitung.
4. **FormRequest** untuk validasi input.
5. **Policy** bila model baru punya akses per-role/per-pemilik.
6. **Controller tipis** + route di group yang benar (`routes/web.php`).
7. **Blade** memakai komponen `x-*` yang sudah ada, tanpa hex literal.
8. **Test** (lihat [`testing.md`](testing.md)): happy path, validasi, otorisasi,
   dan satu kasus gagal khusus.
9. **Dokumentasi** bila ada keputusan arsitektur baru → ADR di `docs/adr/`.
10. Jalankan `vendor/bin/pint --dirty --format agent`, `vendor/bin/phpstan analyse`,
    `php artisan test --compact`.

---

## 13. Di mana mencari sesuatu

| Pertanyaan | Buka |
|---|---|
| Tabel & kolom | `docs/database-design.md`, `database/migrations/` |
| Aturan cuti | `app/Actions/Cuti/`, `docs/database-design.md` §aturan bisnis |
| Perhitungan TUKIN | `app/Actions/Laporan/Hitung*`, `config/tunjangan.php` |
| Alur presensi | `app/Actions/Presensi/StorePresensiAction.php` |
| WFH | `app/Actions/Wfh/` |
| Impor data lama | `docs/etl-runbook.md`, `app/Actions/Etl/` |
| Log aktivitas | `app/Http/Middleware/CatatAktivitas.php`, `app/Actions/Log/`, `docs/adr/0025-log-aktivitas.md` |
| Deployment & cron | `docs/panduan-deployment.md` |
| Gaya kode & pola CRUD | `CONTRIBUTING.md` |
| Konvensi UI | `docs/konvensi-ui.md` |
| Keputusan desain + alasannya | `docs/adr/` |
