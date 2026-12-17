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
    public function __construct(
        private readonly CatatHistoriWfhAction $catatHistori,
    ) {}

    /**
     * @param  array{wfh_aktif?: bool|int|string|null, wfh_minggu_acuan: string, wfh_kelompok_acuan: string, wfh_grup?: string|null, wfh_grup_acara?: string|null}  $data
     */
    public function __invoke(array $data): void
    {
        $zonaWaktu = (string) config('presensi.zona_waktu', 'Asia/Jakarta');
        $mingguAcuan = CarbonImmutable::parse($data['wfh_minggu_acuan'], $zonaWaktu)
            ->startOfWeek(CarbonInterface::MONDAY)
            ->toDateString();

        $aktif = filter_var($data['wfh_aktif'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $grup = TentukanShiftEfektifAction::parseGrup($data['wfh_grup'] ?? TentukanShiftEfektifAction::GRUP_DEFAULT);
        $grup = $grup === [] ? ['A', 'B'] : $grup;

        /*
         * Kelompok acara hanya dipakai jadwal per tanggal dan penugasan,
         * tidak masuk urutan giliran rolling.
         */
        $grupAcara = array_values(array_diff(
            TentukanShiftEfektifAction::parseGrup($data['wfh_grup_acara'] ?? ''),
            $grup,
        ));

        $acuan = (string) $data['wfh_kelompok_acuan'];
        $acuan = in_array($acuan, $grup, true) ? $acuan : $grup[0];

        DB::transaction(function () use ($aktif, $mingguAcuan, $acuan, $grup, $grupAcara): void {
            Pengaturan::simpan('wfh_aktif', $aktif ? '1' : '0');
            Pengaturan::simpan('wfh_minggu_acuan', $mingguAcuan);
            Pengaturan::simpan('wfh_kelompok_acuan', $acuan);
            Pengaturan::simpan('wfh_grup', implode(',', $grup));
            Pengaturan::simpan('wfh_grup_acara', implode(',', $grupAcara));

            ($this->catatHistori)();
        });
    }
}
