<?php

namespace App\Actions\Wfh;

use App\Models\Pengaturan;
use App\Models\WfhHari;
use App\Models\WfhKonfigurasiHistori;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Catat kondisi konfigurasi WFH saat ini sebagai riwayat yang berlaku sejak
 * tanggal tertentu (default hari ini).
 *
 * Dipanggil setiap kali pengaturan atau pola hari disimpan. Baris riwayat
 * dipakai TentukanShiftEfektifAction untuk menghitung tanggal lampau, sehingga
 * perubahan hari ini tidak mengubah laporan kemarin.
 */
class CatatHistoriWfhAction
{
    public function __invoke(?CarbonInterface $berlakuMulai = null): void
    {
        $zonaWaktu = (string) config('presensi.zona_waktu', 'Asia/Jakarta');
        $tanggal = CarbonImmutable::parse(
            ($berlakuMulai ?? CarbonImmutable::now($zonaWaktu))->format('Y-m-d'),
            $zonaWaktu,
        );

        $grup = TentukanShiftEfektifAction::parseGrup(
            (string) Pengaturan::nilai('wfh_grup', TentukanShiftEfektifAction::GRUP_DEFAULT),
        );
        $grup = $grup === [] ? ['A', 'B'] : $grup;

        $pola = WfhHari::query()
            ->get()
            ->groupBy('kelompok')
            ->map(fn ($items): array => $items->pluck('hari')->values()->all())
            ->all();

        $minggu = Pengaturan::nilai('wfh_minggu_acuan');
        $kelompokAcuan = Pengaturan::nilai('wfh_kelompok_acuan');

        WfhKonfigurasiHistori::query()->updateOrCreate(
            ['berlaku_mulai' => $tanggal->toDateString()],
            [
                'aktif' => Pengaturan::nilai('wfh_aktif', '0') === '1',
                'minggu_acuan' => $minggu === null || $minggu === '' ? null : $minggu,
                'kelompok_acuan' => $kelompokAcuan === null || $kelompokAcuan === '' ? null : $kelompokAcuan,
                'grup' => implode(',', $grup),
                'pola' => $pola,
            ],
        );
    }
}
