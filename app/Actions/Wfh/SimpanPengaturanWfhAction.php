<?php

namespace App\Actions\Wfh;

use App\Models\Pengaturan;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Simpan pengaturan rolling WFH dari form admin (#169).
 */
class SimpanPengaturanWfhAction
{
    /**
     * @param  array{wfh_aktif?: bool|int|string|null, wfh_minggu_acuan: string, wfh_kelompok_acuan: string}  $data
     */
    public function __invoke(array $data): void
    {
        $mingguAcuan = CarbonImmutable::parse($data['wfh_minggu_acuan'], $this->zonaWaktu())
            ->startOfWeek(CarbonInterface::MONDAY)
            ->toDateString();

        $aktif = filter_var($data['wfh_aktif'] ?? false, FILTER_VALIDATE_BOOLEAN);

        DB::transaction(function () use ($aktif, $mingguAcuan, $data): void {
            Pengaturan::simpan('wfh_aktif', $aktif ? '1' : '0');
            Pengaturan::simpan('wfh_minggu_acuan', $mingguAcuan);
            Pengaturan::simpan('wfh_kelompok_acuan', $data['wfh_kelompok_acuan']);
        });
    }

    private function zonaWaktu(): string
    {
        return (string) config('presensi.zona_waktu', 'Asia/Jakarta');
    }
}
