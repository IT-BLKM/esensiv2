# Rancangan Database Final — presensigps (rewrite: esensiv2)

> Sumber kebenaran untuk pembuatan migration. Disahkan setelah review desain (2026).
> **Diperbarui 23 Des 2026** setelah absen pulang ulang, log aktivitas pengguna, WFH bergilir, role ketua, cuti sakit/izin, penangguhan, dan persiapan impor data lama.
> Database: MariaDB/MySQL · Laravel 13 · PHP 8.5.

## Perubahan dari rancangan awal

| # | Perubahan | Alasan |
|---|---|---|
| 1 | `presensi.id_cuti` → **`id_pengajuan`** | Jejak audit (pengajuan mana, disetujui siapa) + pembatalan presisi: `DELETE WHERE id_pengajuan = X` |
| 2 | `presensi` unique dibalik jadi **`(tgl_presensi, id_pegawai)`** | Satu index melayani monitoring per tanggal & cek dobel per pegawai |
| 3 | `foto_*` & `koordinat_*` di presensi → **nullable** | Baris cuti/sakit/dl dibuat otomatis saat approve — tanpa foto & koordinat |
| 4 | `cuti.tabungan_cuti` → **`maks_bawa`** + tabel baru **`saldo_cuti`** | Tabungan = saldo per pegawai per tahun asal (jendela 2 tahun), bukan aturan di tabel master |
| 5 | `pengajuan.disetujui_oleh` → FK **`user.id`** (bukan pegawai) | Approver = user role `admin`/`ketua` — admin tidak tentu punya baris pegawai, ketua justru wajib (#177) |
| 6 | `user` + kolom **`nama`** | Nama tampilan untuk admin non-pegawai |
| 7 | `CHECK` constraint di `pengajuan` | Menjamin `jenis='cuti'` ⇔ `id_cuti` terisi di level database |
| 8 | Timestamps di tabel master | Konsistensi & audit |
| 9 | `pengajuan` + **`mode_dl`** (`full`/`setengah`, NULL = full) | DL penuh membuat baris `dl` otomatis; DL setengah hanya absen masuk sekali tanpa check-out |
| 10 | Tabel **`hari_libur`** | Hari libur nasional/cuti bersama tidak dihitung sebagai hari kerja |
| 11 | Tabel **`pengaturan`** (key-value) + **`lokasi_kantor`** | Admin dapat mengubah banyak lokasi/radius kantor dari aplikasi; `config/presensi.php` tetap menjadi fallback |
| 12 | Tabel **`penggantian_keterlambatan`** | Snapshot audit penggantian TL (target pulang, batas, menit, terpenuhi) |
| 13 | Tabel TUKIN: **`tukin_nominal`, `tukin_periode`, `tukin_koreksi`, `tunjangan_tingkat`** | Rekap TUKIN: nominal per jabatan opsional, kunci periode payroll, koreksi ber-audit, aturan TL/PSW dapat diedit admin |
| 14 | Tabel **`password_reset_log`** | Audit reset password pegawai oleh admin |
| 15 | `pegawai` + **`tmt`** (#175) & **`aktif`**; tabel **`pegawai_wfh_kelompok`**, **`wfh_hari`**, **`wfh_jadwal`**, **`wfh_konfigurasi_histori`** | Syarat masa kerja cuti besar; pegawai nonaktif dikecualikan dari laporan; kelompok WFH fleksibel dan ber-riwayat |
| 16 | `jam_kerja` + **`wfh`**; `pengaturan` + kunci WFH (#160/#169) | Shift WFH boleh absen di luar radius; rolling mingguan diatur admin |
| 17 | `pengajuan` + **`rawat_inap`** (#171/#173) & **`id_pengajuan_induk`** (#174) | Penanda rawat inap; jejak potongan C01 akibat C03 melebihi batas |
| 18 | `saldo_cuti.ditangguhkan`, `pengajuan.ditangguhkan_pada/alasan_tangguh`, status **`ditangguhkan`** (#176); `user.role` + **`ketua`** (#177) | Penangguhan cuti tahunan dibawa penuh; ketua berhak memutus pengajuan |
| 19 | Tabel **`log_aktivitas`** | Jejak audit semua aktivitas pengguna: akun, waktu, perangkat, IP, status, dan data masukan tersaring |

---

## Skema

```
user (satu-satunya tabel auth — guard "web")
-----
id               primary key
nama             varchar(255)                      ← tampilan admin
email            varchar(255) unique
password         varchar(255)
role             enum('pegawai','admin','ketua')   ← ketua = pegawai + hak putus pengajuan (#177)
remember_token   varchar(100) nullable
created_at       datetime
updated_at       datetime

pegawai
-----
id               primary key
user_id          → user.id, unique                  (1 user : 1 pegawai)
id_dept          → departemen.id
nip              varchar(18) unique                 (business key & login NIP)
nama             varchar(255)
jabatan          varchar(255)
tmt              date nullable                      -- tanggal mulai tugas; syarat cuti besar 5 tahun (#175)
aktif            boolean default true               -- pegawai nonaktif tetap menyimpan riwayat, tapi tidak masuk laporan
foto             varchar(255) nullable
no_hp            varchar(15)
created_at       datetime
updated_at       datetime

pegawai_wfh_kelompok
-----
id               primary key
id_pegawai       → pegawai.id (cascade)
kelompok         varchar(10)                        -- kode kelompok bebas, bukan hanya A/B
mulai            date                               -- berlaku sejak tanggal ini
sampai           date nullable                      -- NULL = masih berlaku
unique           (id_pegawai, kelompok, mulai)

wfh_hari
-----
id               primary key
kelompok         varchar(10)
hari             varchar(10)                        -- Senin..Minggu
unique           (kelompok, hari)                   -- tanpa baris = WFH semua hari kerja

wfh_jadwal
-----
id               primary key
tanggal          date
kelompok         varchar(10)
unique           (tanggal, kelompok)                -- jadwal satu hari, didahulukan dari rolling

wfh_jadwal_log (jejak audit perubahan jadwal)
-----
id               primary key
tanggal          date                               -- tanggal jadwal yang diubah
kelompok         varchar(10)
aksi             varchar(10)                        -- tambah / hapus
id_admin         → user.id nullable (null on delete)
admin_nama       varchar(255)
created_at       timestamp

wfh_konfigurasi_histori
-----
id               primary key
berlaku_mulai    date unique
aktif            boolean
minggu_acuan     date nullable
kelompok_acuan   varchar(10) nullable
grup             varchar(100)                       -- daftar kode dipisah koma (urutan giliran)
pola             json nullable                      -- kelompok → daftar hari
created_at       timestamp

departemen
-----
id               primary key
kode             varchar(4) unique
nama             varchar(255)
created_at       datetime
updated_at       datetime

jam_kerja (master shift — TANPA kolom hari)
-----
id               primary key
kode             varchar(4) unique
nama             varchar(25)
awal_masuk       time
jam_masuk        time
akhir_masuk      time
jam_pulang       time
wfh              boolean default false   -- WFH: absen diizinkan dari luar radius kantor
created_at       datetime
updated_at       datetime

cuti (aturan per jenis — tanpa saldo)
-----
id               primary key
kode             varchar(4) unique
nama             varchar(25)
maks_hari        int nullable      -- batas per sekali pengajuan (null = tanpa batas)
kuota            int nullable      -- hak per tahun; alasan penting = null
maks_bawa        int               -- sisa maks yang ditabung per tahun (tahunan=6, lainnya=0)
created_at       datetime
updated_at       datetime
-- master saat ini: C01 Tahunan 12/12/6 · C02 Bersalin 90/90/0 · C03 Alasan Penting 5/null/0
--                   C04 Besar 90/90/0 · C05 Sakit null/null/0 · C06 Izin 2/2/0
-- format: maks_hari/kuota/maks_bawa

saldo_cuti (TABUNGAN per tahun asal — jendela 2 tahun)
-----
id               primary key
id_pegawai       → pegawai.id
id_cuti          → cuti.id
tahun_sumber     int               -- tahun asal tabungan (sisa kuota tahun X)
saldo            int               -- sisa tabungan tahun itu (max = maks_bawa)
ditangguhkan     boolean default false -- baris penangguhan (#176): dibawa penuh tanpa batas maks_bawa
sumber           string(20) default 'manual' -- asal baris: etl/admin/rollover/ditangguhkan/manual (#203)
created_at       datetime
updated_at       datetime
UNIQUE(id_pegawai, id_cuti, tahun_sumber, ditangguhkan)  -- baris biasa + baris ditangguhkan boleh sejajar

pengajuan
-----
id               primary key
id_pegawai       → pegawai.id
id_cuti          → cuti.id nullable                -- wajib terisi saat jenis='cuti' (lihat CHECK)
id_pengajuan_induk → pengajuan.id nullable            -- potongan C01 dari pengajuan C03 (#174)
tanggal_mulai    date
tanggal_berakhir date
jenis            enum('cuti','sakit','dl')
rawat_inap       boolean default false               -- penanda cuti sakit rawat inap (#171/#173)
mode_dl          enum('full','setengah') nullable   -- NULL lama = full
keterangan       varchar(255)
lampiran         varchar(255) nullable             -- wajib diisi via validasi utk sakit & alasan penting
status           enum('pending','approved','rejected','ditangguhkan')
disetujui_oleh   → user.id nullable                -- approver = user (admin), bukan pegawai
disetujui_pada   datetime nullable
catatan          varchar(255) nullable             -- alasan reject / catatan admin
ditangguhkan_pada datetime nullable                -- kapan status berubah ke ditangguhkan (#176)
alasan_tangguh   varchar(255) nullable             -- alasan wajib penangguhan admin (#176)
created_at       datetime
updated_at       datetime
CHECK ((jenis='cuti' AND id_cuti IS NOT NULL)
    OR (jenis IN ('sakit','dl') AND id_cuti IS NULL))
INDEX(status)

presensi
-----
id               primary key
id_pegawai       → pegawai.id
id_jam_kerja     → jam_kerja.id nullable           -- snapshot jadwal; terisi saat status='hadir'
id_pengajuan     → pengajuan.id nullable           -- ← pengganti id_cuti; terisi ⇔ status ≠ 'hadir'
tgl_presensi     date
jam_masuk        time nullable
jam_keluar       time nullable
foto_masuk       varchar(255) nullable
foto_keluar      varchar(255) nullable
koordinat_masuk  varchar(255) nullable
koordinat_keluar varchar(255) nullable
status           enum('hadir','cuti','sakit','dl')
created_at       datetime
updated_at       datetime
UNIQUE(tgl_presensi, id_pegawai)                    -- anti dobel + query monitoring per tanggal

konfigurasi_jam_kerja
-----
id               primary key
id_pegawai       → pegawai.id
id_jam_kerja     → jam_kerja.id
hari             enum('Senin','Selasa','Rabu','Kamis','Jumat','Sabtu','Minggu')
UNIQUE(id_pegawai, hari)                            -- satu shift per hari per pegawai
created_at       datetime
updated_at       datetime

hari_libur
-----
id               primary key
tanggal          date UNIQUE
nama             varchar(255)
created_at       datetime
updated_at       datetime

penggantian_keterlambatan (snapshot audit, satu baris per presensi)
-----
id               primary key
id_presensi      → presensi.id, UNIQUE
tanggal          date
jam_mulai        time                 -- jam pulang shift
jam_selesai      time nullable        -- jam keluar aktual
target_pulang    time nullable        -- jam pulang + menit terlambat
batas_pulang     time nullable        -- target + 5 menit
menit_terlambat  smallint
menit_diganti    smallint default 0
bisa_diganti     boolean default true
terpenuhi        boolean default false
catatan          varchar(255) nullable
created_at       datetime
updated_at       datetime

pengaturan (key-value)
-----
id               primary key
kunci            varchar(255) UNIQUE   -- wfh_aktif, wfh_minggu_acuan, wfh_kelompok_acuan,
                                        -- wfh_grup, wfh_grup_acara, batas_akhir_pulang
nilai            text nullable
created_at       datetime
updated_at       datetime

lokasi_kantor (semua titik yang boleh dipakai absen)
-----
id               primary key
nama             varchar(100)
latitude         varchar(20)
longitude        varchar(20)
radius           integer unsigned   -- meter
created_at       datetime
updated_at       datetime

password_reset_log
-----
id               primary key
admin_id         → user.id
id_pegawai       → pegawai.id
created_at       timestamp

log_aktivitas (jejak semua aktivitas pengguna; dibersihkan berkala)
-----
id               primary key
id_user          → user.id nullable (null on delete)
nama_akun        varchar(255) nullable     -- snapshot saat aktivitas
role_akun        varchar(20) nullable
modul            varchar(50)
aksi             varchar(30)
deskripsi        varchar(255) nullable
metode           varchar(10)
rute             varchar(255) nullable
url              varchar(2048)
ip               varchar(45) nullable
user_agent       text nullable
perangkat        varchar(20) nullable      -- Desktop/Ponsel/Tablet/Bot
sistem_operasi   varchar(50) nullable
peramban         varchar(50) nullable
status_http      smallint unsigned nullable
properti         json nullable             -- masukan tersaring
created_at       timestamp
index            (created_at, id), (id_user, created_at),
                 (modul, created_at), (aksi, created_at)

tukin_nominal (nominal dasar per jabatan; OPSIONAL)
-----
id               primary key
jabatan          varchar(255) UNIQUE
nominal          bigint unsigned       -- rupiah
keterangan       varchar(255) nullable
created_at       datetime
updated_at       datetime

tukin_periode (kunci payroll per bulan)
-----
id               primary key
tahun            smallint unsigned
bulan            tinyint unsigned
terkunci         boolean default true
dikunci_oleh     → user.id nullable
dikunci_pada     datetime nullable
dibuka_oleh      → user.id nullable
dibuka_pada      datetime nullable
catatan          varchar(255) nullable
created_at       datetime
updated_at       datetime
UNIQUE(tahun, bulan)

tukin_koreksi (audit trail; tidak pernah dihapus)
-----
id               primary key
id_pegawai       → pegawai.id
tahun            smallint unsigned
bulan            tinyint unsigned
persen           decimal(6,2)          -- boleh negatif
alasan           varchar(255)
dibuat_oleh      → user.id nullable
created_at       datetime
updated_at       datetime
INDEX(id_pegawai, tahun, bulan)

tunjangan_tingkat (aturan TL/PSW yang dapat diedit admin)
-----
id               primary key
kategori         varchar(32)           -- keterlambatan | pulang_cepat
level            varchar(16)           -- TL1–TL3, PSW1–PSW4
min              smallint unsigned     -- menit
max              smallint unsigned nullable  -- NULL = tanpa batas
persen           decimal(5,2)
created_at       datetime
updated_at       datetime
UNIQUE(kategori, level)
INDEX(kategori, min)

konfigurasi_lokasi → tabel `pengaturan` → fallback config/presensi.php ← .env
  PRESENSI_LAT, PRESENSI_LONG, PRESENSI_RADIUS
```

### Catatan index
- `UNIQUE(tgl_presensi, id_pegawai)` melayani: monitoring `WHERE tgl_presensi=?`, rekap `WHERE tgl_presensi BETWEEN ...`, cek dobel/histori `WHERE id_pegawai=? AND tgl_presensi=?` (equality dua kolom → tetap lompat).
- Kolom FK (`id_pegawai`, `id_pengajuan`, dst) otomatis terindeks oleh InnoDB untuk join — `DELETE WHERE id_pengajuan=X` ikut cepat.

---

## Aturan bisnis yang menempel di skema

1. **Hari kerja** = hari dalam rentang yang punya shift di `konfigurasi_jam_kerja` untuk pegawai itu (default bila tidak ada konfigurasi: Senin–Jumat) **dan bukan hari libur** di tabel `hari_libur`. Dipakai untuk: hitung hari pengajuan (cuti Jum–Min = 1 hari), menentukan baris presensi yang dibuat saat approve, dan menandai alpa di laporan.
2. **Tanpa shift di hari itu** → presensi ditolak dengan pesan ramah (tombol disabled di halaman + JSON error terstruktur di server), bukan error 500.
3. **Submit & approve pengajuan** mengecek tabrakan dua kali: ada presensi `hadir` di rentang ATAU pengajuan approved lain tumpang tindih → **tolak utuh** dengan pesan menyebut tanggalnya.
4. **Approve (satu transaksi):** update `status` + `disetujui_oleh/disetujui_pada` + insert baris presensi **hanya untuk hari kerja** (`status = pengajuan.jenis`, `id_pengajuan` terisi). **`saldo_cuti` TIDAK diubah saat approve** — konsumsi dihitung dari baris presensi + saldo.
5. **Batalkan approved:** `DELETE presensi WHERE id_pengajuan = X` + kembalikan status. Saldo tidak perlu disentuh. Pengajuan approved tidak boleh diedit — hanya dibatalkan.
6. **Cuti tahunan — reset tiap 1 Januari (keputusan):**
   - Kuota 12 hari **per tahun kalender**, otomatis "reset" karena dihitung terhadap tahun berjalan — tidak ada kolom saldo tahunan yang harus di-nol-kan.
   - `tersedia(Y) = 12 + sisa(saldo tahun_sumber Y-1) + sisa(saldo tahun_sumber Y-2)` → **maks 24 hari**. Sisa tiap tabungan dihitung setelah dikurangi pemakaian tahun-tahun sebelumnya secara FIFO: hibah tabungan berlaku dua tahun, jadi hari yang sudah dipakai tahun lalu tidak muncul lagi (#203).
   - Urutan pakai: **tabungan `tahun_sumber` paling lama dulu (FIFO)** — Y-2 dulu, baru Y-1, baru kuota tahun berjalan. *(Keputusan issue #7, 2026-11-19; menggantikan rekomendasi awal "kuota tahun berjalan dulu". PP 11/2017 hanya membatasi total 12/18/24 — Pasal 311/313 — dan tidak mengatur urutan, jadi FIFO adalah kebijakan sistem.)*
   - **Rollover tabungan (otomatis 1 Januari pukul 00.05):** `saldo(tahun_sumber=Y-1) = min(sisa kuota tahun Y-1, maks_bawa)` — diturunkan dari `kuota − jumlah baris presensi cuti tahunan tahun Y-1 − hari ditangguhkan tahun Y-1`.
   - Tabungan `tahun_sumber ≤ Y-2` hangus **otomatis** lewat filter query `tahun_sumber >= Y-2` — tidak perlu proses hapus.
   - Implementasi: command `cuti:rollover-tahunan` (idempotent) + `Schedule::command(...)->yearlyOn(1, 1, '00:05')`. Command yang sama juga dipanggil **lazily** dari `HitungSisaCutiAction` bila rollover tahun sebelumnya belum jalan (jaring pengaman bila cron mati saat 1 Januari).
7. **Bersalin diambil tahun Y** → tabungan tahun Y tidak dibuat dan sisa tahunan tahun Y = 0 (hangus). **Besar:** syarat masa kerja 5 tahun sejak TMT pegawai (#175). **Alasan Penting (C03):** `kuota = null`, maks 5 hari per pengajuan; kelebihan hari dipotong dari C01 lewat pengajuan potongan bertaut `id_pengajuan_induk` (#174). **Sakit (C05):** tanpa kuota tahunan. **Izin (C06):** kuota 2 hari per tahun.
8. **Penangguhan Cuti Tahunan (admin, #176):** pengajuan C01 induk berstatus `approved` dapat diubah ke `ditangguhkan` (alasan wajib) selama periode belum lewat dan TUKIN belum terkunci. Baris presensi dihapus; hari kerjanya dicatat ke `saldo_cuti(ditangguhkan=true)` **per tahun kalender** (pengajuan lintas tahun dipecah, #203) — dibawa **penuh** ke tahun depan tanpa batas `maks_bawa`, sehingga `tersedia(Y+1) = 12 + saldo biasa + saldo ditangguhkan`. Sisa kuota + rollover tahun asal ikut dikurangi (dihitung sebagai pemakaian) supaya tidak dobel. Sinkronisasi hanya memperbarui baris turunan sistem (`sumber = rollover`), tidak pernah isian `admin`/`etl`. Pengembalian ke `approved` membatalkan penangguhan: presensi dibuat ulang (bila tidak ada bentrok) dan baris ditangguhkan dihitung ulang — angka selalu diturunkan ulang dari pengajuan, bukan akumulasi.
9. **Semua hitungan cuti diturunkan** dari baris presensi (hari kerja) + `saldo_cuti` — tidak ada angka yang disimpan di dua tempat.
10. **Presensi in/out:** cek radius server-side (Haversine vs `config/presensi.php`), foto base64 → file privat, `UNIQUE(tgl_presensi, id_pegawai)` + transaksi anti race.
11. **Hari pengajuan dihitung hari kerja**, bukan hari kalender (cuti Jum–Min = 1 hari kerja).
12. **Penggantian keterlambatan (TL) hari yang sama:** hanya TL 1–30 menit yang dapat diganti. Target pulang = `jam_pulang` shift + menit terlambat (dibulatkan ke bawah); absen pulang **pada atau setelah target** dianggap mengganti (pulang lebih lama juga dihitung; toleransi 5 menit hanya batas tampilan/audit). TL >30 menit tidak dapat diganti dan langsung mengikuti TL2/TL3. Penggantian hanya menghapus TL; PSW tetap dihitung. Snapshot disimpan di `penggantian_keterlambatan` saat absen pulang; baris lama tanpa snapshot tetap dapat dihitung dari jam masuk/keluar. Bila penggantian belum terpenuhi, pegawai dapat melakukan **absen pulang ulang** pada hari yang sama (sebelum periode TUKIN dikunci): `jam_keluar`, `foto_keluar`, dan `koordinat_keluar` diganti, foto lama dihapus, dan snapshot dihitung ulang dari baris presensi (ADR-0026). Di laporan, TL yang sudah diganti tetap tercatat sebagai `H!` tetapi tidak memotong TUKIN.
13. **Hari libur:** tanggal di `hari_libur` bukan hari kerja. Hari libur tidak membuat baris presensi saat approve dan tidak dihitung alpa pada laporan. Admin mengelola lewat menu **Hari Libur**; halaman memberi peringatan bila tahun berjalan belum punya hari libur.
14. **TUKIN — dasar perhitungan:** satu baris presensi `hadir` menghasilkan paling banyak satu tingkat TL dan satu tingkat PSW. Tingkat dan persentase dibaca dari `tunjangan_tingkat`; bila tabel kosong, fallback ke `config/tunjangan.php` (TL1–TL3, PSW1–PSW4). Menit dihitung dari detik penuh (detik dibuang): `07:30:56` masih `07:30` (tidak terlambat), `08:00:59` masih TL1, dan `08:01:00` baru TL2. Baris tanpa jam masuk dianggap TL3; baris tanpa jam keluar setelah shift berakhir dianggap PSW4. Shift yang masuk `PRESENSI_KODE_JAM_KERJA_DIABAIKAN` (default `JK03`) dan DL setengah hari tidak dihitung.
15. **TUKIN — nominal & koreksi:** `tukin_nominal` menyimpan nominal dasar per **jabatan** dan bersifat opsional. Bila diisi, potongan rupiah = `nominal × totalPersenAkhir / 100`; bila kosong, laporan hanya menampilkan persentase. `tukin_koreksi` menambah/mengurangi persentase dengan alasan, pembuat, dan waktu; koreksi tidak dihapus, pembatalan dilakukan dengan koreksi bernilai berlawanan. Total akhir = TL + PSW + koreksi.
16. **TUKIN — kunci periode:** `tukin_periode` menyimpan status kunci per bulan. Saat terkunci, presensi baru, approval, dan pembatalan approval yang menyentuh bulan tersebut ditolak; koreksi TUKIN tetap diizinkan karena ber-audit. Admin dapat membuka kunci dari halaman TUKIN.
17. **Keluaran TUKIN:** rekap semua pegawai, rincian per tanggal, rekap per departemen, tren 12 bulan, slip/berita acara per pegawai (PDF), serta ekspor PDF/Excel A4 portrait dengan header Kemenkes. Halaman TUKIN pegawai hanya menampilkan data milik sendiri.
18. **Role Ketua (#177):** `user.role` bertambah nilai `ketua` — pegawai yang berhak **menyetujui/menolak** pengajuan semua pegawai. Ketua wajib tertaut ke baris `pegawai` (dijamin command `ketua:aktifkan {email}`; `PengajuanPolicy` menolak ketua tanpa pegawai). Route panel persetujuan memakai `role:admin,ketua` (dashboard + daftar/detail/lampiran/approve/reject), route master data tetap `role:admin`, dan halaman pegawai diperluas `role:pegawai,ketua`. Yang tetap khusus admin: buat pengajuan, batalkan persetujuan, dan penangguhan. `disetujui_oleh` menampilkan nama ketua di histori pengajuan.
19. **WFH bergilir:** `jam_kerja.wfh` menandai shift yang boleh absen di luar radius kantor. Daftar kelompok rolling ada di `pengaturan.wfh_grup` (urutan = urutan giliran; bebas, bukan hanya A/B); kelompok acara/khusus yang tidak ikut giliran (mis. `23DES`, `4JAN`) ada di `pengaturan.wfh_grup_acara`, sehingga kegiatan satu hari tidak menggeser rotasi. Keanggotaan pegawai disimpan ber-tanggal di `pegawai_wfh_kelompok` (satu pegawai boleh lebih dari dua kelompok); pola hari per kelompok di `wfh_hari` (tanpa baris = semua hari kerja). Bila `pengaturan.wfh_aktif = 1` dan `wfh_minggu_acuan` terisi, kelompok bergiliran mingguan memakai shift `JWFH` pada hari yang masuk polanya; pada hari pola itu kelompok lain memakai `JK02` (kantor), sedangkan hari di luar pola memakai jadwal normal pegawai. Shift yang diabaikan (mis. `JK03` akhir pekan) tidak ditimpa; shift pengganti juga hanya dipakai bila kompatibel (shift terjadwal bukan lintas hari, jam buka tidak lebih lambat, jam pulang tidak lebih awal), dan keputusan WFH tetap dipakai untuk validasi radius. `wfh_kelompok_acuan` menentukan kelompok WFH pada minggu acuan. Untuk kegiatan satu hari (mis. WFH 23 Des atau 4 Jan), `wfh_jadwal` menyimpan tanggal + kelompok dan **didahulukan** dari rolling: kelompok tercantum memakai `JWFH`, pegawai lain tetap memakai shift terjadwalnya, tanpa perlu rolling aktif. Semua pemakai jadwal (presensi, rekap, TUKIN) wajib lewat `TentukanShiftEfektifAction` agar konsisten. Konfigurasi rolling yang berlaku disimpan di `wfh_konfigurasi_histori`, sehingga perubahan pengaturan hari ini tidak mengubah laporan lampau.
20. **Cuti sakit & izin (#171–#173):** C05 (Cuti Sakit) dan C06 (Izin) adalah master `cuti` yang dipakai pengajuan berjenis `cuti` dengan `id_cuti` C05/C06. `rawat_inap` hanya bermakna untuk C05. Jenis `sakit` (tanpa `id_cuti`) tetap ada untuk pengajuan sakit yang tidak memilih master cuti. Potongan TUKIN cuti sakit mengikuti aturan persentase per hari setelah batas yang berlaku.
21. **Pegawai nonaktif:** `pegawai.aktif = false` menandai pegawai yang sudah tidak bertugas. Seluruh riwayat (presensi, pengajuan, saldo) tetap tersimpan dan data master tetap menampilkannya dengan penanda, tetapi query rekap/laporan (kehadiran, TUKIN, tren, monitoring, pilihan pegawai di halaman laporan/TUKIN) memakai scope `aktif()` sehingga tidak ikut dihitung.
22. **Log aktivitas:** middleware `CatatAktivitas` mencatat setiap permintaan web pengguna terautentikasi (termasuk percobaan login, login gagal, dan logout) ke `log_aktivitas`. Waktu disimpan UTC mengikuti ADR-0010 dan ditampilkan WIB; akun disimpan sebagai FK plus snapshot nama/role; perangkat/OS/peramban dideteksi dari user-agent. Data masukan dibersihkan `MasukanAmanAction`: password/token/secret disamarkan, berkas hanya metadata, base64/data URI dibuang, string panjang dipotong. Halaman **Log** hanya untuk admin (`LogAktivitasPolicy`) dan read-only. Masa simpan default 365 hari (`LOG_SIMPAN_HARI`; `0` = selamanya) dibersihkan perintah `log:bersihkan` yang dijadwalkan harian 00:30 WIB.
