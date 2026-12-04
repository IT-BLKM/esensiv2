<?php

namespace App\Actions\Wfh;

use App\Models\Pengaturan;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Baca pengaturan rolling WFH untuk halaman admin (#169).
 */
class AmbilPengaturanWfhAction
{
    public function __construct(
        private readonly TentukanShiftEfektifAction $tentukanShift,
    ) {}

    /**
     * @return array{
     *     aktif: bool,
     *     minggu_acuan: string,
     *     kelompok_acuan: string,
     *     kelompok_minggu_ini: string|null
     * }
     */
    public function __invoke(): array
    {
        $sekarang = CarbonImmutable::now($this->zonaWaktu());

        return [
            'aktif' => $this->tentukanShift->rollingAktif(),
            'minggu_acuan' => ($this->tentukanShift->mingguAcuan()
                ?? $sekarang->startOfWeek(CarbonInterface::MONDAY))->toDateString(),
            'kelompok_acuan' => $this->tentukanShift->kelompokAcuan(),
            'kelompok_minggu_ini' => $this->tentukanShift->kelompokWfh($sekarang),
        ];
    }

    private function zonaWaktu(): string
    {
        return (string) config('presensi.zona_waktu', 'Asia/Jakarta');
    }
}
