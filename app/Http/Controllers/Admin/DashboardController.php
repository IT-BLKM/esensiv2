<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Laporan\RekapKehadiranAction;
use App\Actions\Pengajuan\CariPengajuanAdminAction;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /**
     * Dashboard admin memakai RekapKehadiranAction yang sama dengan halaman
     * rekap agar angka keterlambatan tidak berbeda (issue #44).
     *
     * Dashboard ketua (#177) berisi daftar pengajuan yang menunggu
     * keputusan; detail dan aksi setujui/tolak ada di halaman tinjau.
     */
    public function __invoke(
        Request $request,
        RekapKehadiranAction $rekap,
        CariPengajuanAdminAction $cari,
    ): View {
        $user = $request->user();

        if ($user !== null && $user->role === 'ketua') {
            return view('admin.dashboard-ketua', [
                'pengajuanMenunggu' => $cari($user, 'pending'),
            ]);
        }

        $sekarang = CarbonImmutable::now((string) config('presensi.zona_waktu', 'Asia/Jakarta'));
        $bulanan = $rekap->semuaBulanan($sekarang->year, $sekarang->month);
        $tahunan = $rekap->semuaTahunan($sekarang->year);

        $terlambat = array_values(array_filter(
            $bulanan['baris'],
            fn (array $item): bool => $item['hariTerlambat'] > 0,
        ));

        return view('admin.dashboard', [
            'bulan' => $sekarang->month,
            'tahun' => $sekarang->year,
            'labelBulan' => $bulanan['labelPeriode'],
            'ringkasanBulan' => $bulanan['ringkasan'],
            'ringkasanTahun' => $tahunan['ringkasan'],
            'terlambatBulanIni' => array_slice($terlambat, 0, 5),
        ]);
    }
}
