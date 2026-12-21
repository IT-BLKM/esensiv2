<?php

use App\Http\Controllers\Admin\CutiController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\DepartemenController;
use App\Http\Controllers\Admin\HariLiburController;
use App\Http\Controllers\Admin\JamKerjaController;
use App\Http\Controllers\Admin\KonfigurasiJamKerjaController;
use App\Http\Controllers\Admin\LaporanController as LaporanAdminController;
use App\Http\Controllers\Admin\LaporanExportController;
use App\Http\Controllers\Admin\LogAktivitasController;
use App\Http\Controllers\Admin\MonitoringController;
use App\Http\Controllers\Admin\PegawaiController;
use App\Http\Controllers\Admin\PegawaiPasswordController;
use App\Http\Controllers\Admin\PengajuanController as PengajuanAdminController;
use App\Http\Controllers\Admin\PresensiKoreksiController;
use App\Http\Controllers\Admin\RekapKeterlambatanController;
use App\Http\Controllers\Admin\SaldoCutiController;
use App\Http\Controllers\Admin\TukinController;
use App\Http\Controllers\Admin\TukinExportController;
use App\Http\Controllers\Admin\TukinKoreksiController;
use App\Http\Controllers\Admin\TukinNominalController;
use App\Http\Controllers\Admin\TukinPeriodeController;
use App\Http\Controllers\Admin\TunjanganTingkatController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\Pegawai\DashboardController;
use App\Http\Controllers\Pegawai\HistoriPresensiController;
use App\Http\Controllers\Pegawai\LaporanController;
use App\Http\Controllers\Pegawai\PengajuanController;
use App\Http\Controllers\Pegawai\PengajuanDaftarController;
use App\Http\Controllers\Pegawai\PengajuanDetailController;
use App\Http\Controllers\Pegawai\PengajuanFormController;
use App\Http\Controllers\Pegawai\PresensiController;
use App\Http\Controllers\Pegawai\PresensiHalamanController;
use App\Http\Controllers\Pegawai\StorePresensiController;
use App\Http\Controllers\Pegawai\TukinController as TukinPegawaiController;
use App\Http\Controllers\PengajuanLampiranController;
use App\Http\Controllers\PresensiFotoController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect('login');
});

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', DashboardController::class)
        ->middleware('role:pegawai,ketua')
        ->name('dashboard');

    /*
     * Empat halaman isi bottom navigation pegawai (issue #24). Nama route-nya
     * sudah bentuk akhir mengikuti konvensi (panduan-kolaborasi.md §13):
     * tiap issue fitur (#31 #33 #36 #38) mengganti closure ini dengan
     * controller sendiri, nama route tidak berubah sehingga tautan
     * bottom nav tidak pernah rusak. Dibuka juga untuk ketua (#177):
     * ketua adalah pegawai dengan tambahan hak memutuskan pengajuan.
     */
    Route::middleware('role:pegawai,ketua')->group(function () {
        Route::get('/presensi', PresensiHalamanController::class)->name('presensi.index');

        /*
         * Penyimpanan presensi (issue #32): validasi radius, foto privat, dan
         * alur masuk -> pulang di StorePresensiAction. Respons selalu JSON
         * terstruktur agar bisa dibaca halaman presensi (#31).
         */
        Route::post('/presensi', StorePresensiController::class)->name('presensi.store');

        Route::get('/histori', HistoriPresensiController::class)->name('histori.index');
        Route::get('/tukin', TukinPegawaiController::class)->name('tukin.index');

        /*
         * Daftar + form pengajuan pegawai (issue #36–#38). Nama route
         * `pengajuan.index` tetap dipakai bottom navigation; form punya route
         * sendiri `pengajuan.create`.
         */
        Route::get('/pengajuan', PengajuanDaftarController::class)->name('pengajuan.index');
        Route::get('/pengajuan/create', [PengajuanFormController::class, 'create'])->name('pengajuan.create');
        Route::post('/pengajuan', [PengajuanFormController::class, 'store'])->name('pengajuan.store');
        Route::get('/pengajuan/{pengajuan}/edit', [PengajuanFormController::class, 'edit'])->name('pengajuan.edit');
        Route::put('/pengajuan/{pengajuan}', [PengajuanFormController::class, 'update'])->name('pengajuan.update');
        Route::post('/pengajuan/{pengajuan}/cancel', [PengajuanFormController::class, 'cancel'])->name('pengajuan.cancel');
        Route::get('/pengajuan/{pengajuan}/lampiran', PengajuanLampiranController::class)
            ->name('pengajuan.lampiran');
        Route::get('/pengajuan/{pengajuan}', PengajuanDetailController::class)
            ->name('pengajuan.show');

        Route::get('/profil', fn () => view('pegawai.profil'))->name('profil');
    });

    Route::get('/password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::post('/password', [PasswordController::class, 'update'])->name('password.update');

    /*
     * Akses data pengajuan/presensi/laporan. Tidak pakai middleware role:
     * admin boleh semua, pegawai dibatasi Policy ke data miliknya (anti-IDOR).
     * Route memakai binding model, bukan `{nip}`/`{kode}` seperti app lama.
     */
    Route::prefix('pegawai')->name('pegawai.')->group(function () {
        Route::get('/pengajuan', [PengajuanController::class, 'index'])->name('pengajuan.index');
        Route::get('/pengajuan/{pengajuan}/edit', [PengajuanController::class, 'edit'])->name('pengajuan.edit');
        Route::get('/pengajuan/{pengajuan}', [PengajuanController::class, 'show'])->name('pengajuan.show');
        Route::put('/pengajuan/{pengajuan}', [PengajuanController::class, 'update'])->name('pengajuan.update');
        Route::delete('/pengajuan/{pengajuan}', [PengajuanController::class, 'destroy'])->name('pengajuan.destroy');

        Route::get('/presensi', [PresensiController::class, 'index'])->name('presensi.index');
        Route::get('/presensi/{presensi}', [PresensiController::class, 'show'])->name('presensi.show');
        Route::get('/presensi/{presensi}/foto/{jenis}', PresensiFotoController::class)
            ->name('presensi.foto');

        Route::get('/laporan/{pegawai}', [LaporanController::class, 'show'])->name('laporan.show');
    });

    /*
     * Master data dan alur admin (#23, #39, #176): hanya admin. Dashboard
     * dan panel pengajuan (approve/reject) berada di group panel
     * persetujuan setelah blok ini (#177), terbuka untuk admin dan ketua.
     */
    Route::prefix('admin')->name('admin.')->middleware('role:admin')->group(function () {
        Route::get('/pegawai/{pegawai}/password/edit', [PegawaiPasswordController::class, 'edit'])
            ->name('pegawai.password.edit');
        Route::post('/pegawai/{pegawai}/password', [PegawaiPasswordController::class, 'update'])
            ->name('pegawai.password.update');

        /*
         * Route penutup menu sidebar (issue #23). Nama route-nya sudah
         * bentuk akhir mengikuti konvensi (panduan-kolaborasi.md §13): tiap issue
         * fitur mengganti closure ini dengan Route::resource + controller sendiri,
         * nama route `admin.<menu>.index` tidak berubah sehingga tautan sidebar
         * tidak pernah rusak. Departemen sudah diganti di issue #25, jam kerja di #26,
         * konfigurasi jam kerja per pegawai di #29, jenis & aturan cuti di #27,
         * pegawai di #28.
         */
        Route::resource('pegawai', PegawaiController::class)
            ->parameters(['pegawai' => 'pegawai'])
            ->except('show');
        /*
         * Nama parameter dipaksa supaya cocok dengan argumen controller dan policy:
         * `Str::singular('departemen')` menghasilkan `departeman`, dan resource
         * `jam-kerja` menghasilkan wildcard `jam_kerja` bila dibiarkan.
         */
        Route::resource('departemen', DepartemenController::class)
            ->parameters(['departemen' => 'departemen'])
            ->except('show');
        Route::resource('jam-kerja', JamKerjaController::class)
            ->parameters(['jam-kerja' => 'jamKerja'])
            ->except('show');
        Route::resource('cuti', CutiController::class)
            ->parameters(['cuti' => 'cuti'])
            ->except('show');
        Route::resource('hari-libur', HariLiburController::class)
            ->parameters(['hari-libur' => 'hariLibur'])
            ->except('show');
        Route::get('/saldo-cuti', [SaldoCutiController::class, 'index'])->name('saldo-cuti.index');
        Route::get('/saldo-cuti/{pegawai}/edit', [SaldoCutiController::class, 'edit'])->name('saldo-cuti.edit');
        Route::put('/saldo-cuti/{pegawai}', [SaldoCutiController::class, 'update'])->name('saldo-cuti.update');
        Route::get('/monitoring', MonitoringController::class)->name('monitoring.index');

        /*
         * Jejak audit aktivitas pengguna. Hanya admin, dan sengaja read-only:
         * log tidak boleh diubah atau dihapus dari antarmuka. Pembersihan
         * lama dilakukan perintah terjadwal `log:bersihkan`.
         */
        Route::get('/log', [LogAktivitasController::class, 'index'])->name('log.index');
        Route::get('/log/{log}', [LogAktivitasController::class, 'show'])->name('log.show');

        /*
         * Panel pengajuan (issue #39): bagian admin — buat pengajuan atas
         * nama pegawai, batalkan persetujuan, dan penangguhan (#176).
         * Daftar, detail, unduh lampiran, serta approve/reject berada di
         * group panel persetujuan setelah blok ini (#177).
         */
        Route::get('/pengajuan/create', [PengajuanAdminController::class, 'create'])
            ->name('pengajuan.create');
        Route::post('/pengajuan', [PengajuanAdminController::class, 'store'])
            ->name('pengajuan.store');
        Route::post('/pengajuan/{pengajuan}/cancel', [PengajuanAdminController::class, 'cancel'])
            ->name('pengajuan.cancel');
        Route::post('/pengajuan/{pengajuan}/tangguhkan', [PengajuanAdminController::class, 'tangguhkan'])
            ->name('pengajuan.tangguhkan');
        Route::post('/pengajuan/{pengajuan}/batal-tangguhan', [PengajuanAdminController::class, 'batalTangguhan'])
            ->name('pengajuan.batalTangguhan');

        Route::get('/laporan', LaporanAdminController::class)->name('laporan.index');
        Route::get('/rekap-keterlambatan', RekapKeterlambatanController::class)->name('rekap.index');
        Route::get('/laporan/export/excel', [LaporanExportController::class, 'excel'])->name('laporan.export.excel');
        Route::get('/laporan/export/pdf', [LaporanExportController::class, 'pdf'])->name('laporan.export.pdf');
        Route::get('/tukin', TukinController::class)->name('tukin.index');
        Route::get('/tukin/export/excel', [TukinExportController::class, 'excel'])->name('tukin.export.excel');
        Route::get('/tukin/export/pdf', [TukinExportController::class, 'pdf'])->name('tukin.export.pdf');
        Route::get('/tukin/{pegawai}/slip', [TukinExportController::class, 'slip'])->name('tukin.slip');
        Route::post('/tukin/koreksi', [TukinKoreksiController::class, 'store'])->name('tukin.koreksi.store');
        Route::post('/tukin/periode/kunci', [TukinPeriodeController::class, 'kunci'])->name('tukin.periode.kunci');
        Route::post('/tukin/periode/{tukinPeriode}/buka', [TukinPeriodeController::class, 'buka'])->name('tukin.periode.buka');
        Route::resource('tukin-nominal', TukinNominalController::class)
            ->parameters(['tukin-nominal' => 'tukinNominal'])
            ->except('show');
        Route::get('/tunjangan', [TunjanganTingkatController::class, 'index'])->name('tunjangan.index');
        Route::put('/tunjangan', [TunjanganTingkatController::class, 'update'])->name('tunjangan.update');
        Route::get('/konfigurasi', [KonfigurasiJamKerjaController::class, 'index'])->name('konfigurasi.index');
        Route::put('/konfigurasi/lokasi/{lokasiKantor}', [KonfigurasiJamKerjaController::class, 'updateLokasi'])
            ->name('konfigurasi.lokasi.update');
        Route::put('/konfigurasi/batas-akhir-pulang', [KonfigurasiJamKerjaController::class, 'updateBatasAkhirPulang'])
            ->name('konfigurasi.batas-akhir-pulang.update');
        Route::post('/konfigurasi/lokasi', [KonfigurasiJamKerjaController::class, 'storeLokasi'])
            ->name('konfigurasi.lokasi.store');
        Route::delete('/konfigurasi/lokasi/{lokasiKantor}', [KonfigurasiJamKerjaController::class, 'destroyLokasi'])
            ->name('konfigurasi.lokasi.destroy');
        Route::put('/konfigurasi/wfh', [KonfigurasiJamKerjaController::class, 'updateWfh'])
            ->name('konfigurasi.wfh.update');
        Route::put('/konfigurasi/kelompok', [KonfigurasiJamKerjaController::class, 'updateKelompokMassal'])
            ->name('konfigurasi.kelompok.update');
        Route::put('/konfigurasi/pola-wfh', [KonfigurasiJamKerjaController::class, 'updatePola'])
            ->name('konfigurasi.pola-wfh.update');
        Route::post('/konfigurasi/wfh-jadwal', [KonfigurasiJamKerjaController::class, 'storeJadwalWfh'])
            ->name('konfigurasi.wfh-jadwal.store');
        Route::delete('/konfigurasi/wfh-jadwal/{jadwalWfh}', [KonfigurasiJamKerjaController::class, 'destroyJadwalWfh'])
            ->name('konfigurasi.wfh-jadwal.destroy');
        Route::get('/konfigurasi/{pegawai}/edit', [KonfigurasiJamKerjaController::class, 'edit'])
            ->name('konfigurasi.edit');
        Route::put('/konfigurasi/{pegawai}', [KonfigurasiJamKerjaController::class, 'update'])
            ->name('konfigurasi.update');

        /*
         * Koreksi presensi manual: sengaja TIDAK ditautkan di sidebar.
         * Dibuka lewat Ctrl+Alt+K (layout admin) atau URL langsung, lalu wajib
         * password akun admin. CRUD dijaga middleware `koreksi-presensi`.
         */
        Route::prefix('presensi-koreksi')->name('presensi-koreksi.')->group(function () {
            Route::get('/buka', [PresensiKoreksiController::class, 'unlock'])->name('unlock');
            Route::post('/buka', [PresensiKoreksiController::class, 'unlockStore'])
                ->middleware('throttle:6,1')
                ->name('unlock.store');
            Route::post('/kunci', [PresensiKoreksiController::class, 'lock'])->name('lock');

            Route::middleware('koreksi-presensi')->group(function () {
                Route::get('/', [PresensiKoreksiController::class, 'index'])->name('index');
                Route::get('/tambah', [PresensiKoreksiController::class, 'create'])->name('create');
                Route::post('/', [PresensiKoreksiController::class, 'store'])->name('store');
                Route::get('/{presensi}/edit', [PresensiKoreksiController::class, 'edit'])->name('edit');
                Route::put('/{presensi}', [PresensiKoreksiController::class, 'update'])->name('update');
                Route::delete('/{presensi}', [PresensiKoreksiController::class, 'destroy'])->name('destroy');
            });
        });
    });

    /*
     * Panel persetujuan (#177): dashboard + tinjau, setujui, dan tolak
     * pengajuan. Terbuka untuk admin dan ketua; ketua tidak ikut group
     * master data di atas. Route `/pengajuan/create` di group admin
     * didaftarkan lebih dulu supaya tidak tertangkap wildcard
     * `/pengajuan/{pengajuan}` di sini.
     */
    Route::prefix('admin')->name('admin.')->middleware('role:admin,ketua')->group(function () {
        Route::get('/dashboard', AdminDashboardController::class)->name('dashboard');

        Route::get('/pengajuan', [PengajuanAdminController::class, 'index'])->name('pengajuan.index');
        Route::get('/pengajuan/{pengajuan}', [PengajuanAdminController::class, 'show'])
            ->name('pengajuan.show');
        Route::get('/pengajuan/{pengajuan}/lampiran', PengajuanLampiranController::class)
            ->name('pengajuan.lampiran');
        Route::post('/pengajuan/{pengajuan}/approve', [PengajuanAdminController::class, 'approve'])
            ->name('pengajuan.approve');
        Route::post('/pengajuan/{pengajuan}/reject', [PengajuanAdminController::class, 'reject'])
            ->name('pengajuan.reject');
    });
});

/*
 * Satu guard `web`, satu halaman login. Throttle `login` membatasi 5
 * percobaan/menit per identitas + IP dan 10 percobaan/menit per IP
 * (lihat AppServiceProvider), sesuai docs/panduan-kolaborasi.md §13 aturan 7.
 */
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])
        ->middleware('throttle:login')
        ->name('login.store');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');
});

/*
 * Halaman referensi design system (docs/konvensi-ui.md §6).
 * Hanya untuk lingkungan lokal/testing — tidak boleh terlihat di produksi.
 */
if (! app()->isProduction()) {
    Route::get('/dev/komponen', fn () => view('dev.komponen'))->name('dev.komponen');
}
