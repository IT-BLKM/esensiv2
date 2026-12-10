<?php

namespace App\Actions\Wfh;

use App\Models\KonfigurasiJamKerja;
use App\Models\WfhHari;
use Illuminate\Support\Facades\DB;

/**
 * Simpan pola hari WFH per kelompok.
 *
 * Kelompok tanpa baris pola berarti WFH pada semua hari kerja (perilaku
 * lama). Pola hanya membatasi hari mana yang memakai JWFH saat kelompok itu
 * mendapat giliran.
 */
class SimpanPolaWfhAction
{
    public function __construct(
        private readonly TentukanShiftEfektifAction $tentukanShift,
        private readonly CatatHistoriWfhAction $catatHistori,
    ) {}

    /**
     * @param  array<string, list<string>>  $pola  kode kelompok → daftar nama hari
     */
    public function __invoke(array $pola): void
    {
        $grup = $this->tentukanShift->daftarGrup();

        DB::transaction(function () use ($pola, $grup): void {
            WfhHari::query()->delete();

            foreach ($grup as $kelompok) {
                $hari = array_values(array_unique(array_filter(
                    $pola[$kelompok] ?? [],
                    fn (mixed $item): bool => is_string($item) && in_array($item, KonfigurasiJamKerja::HARI, true),
                )));

                foreach ($hari as $namaHari) {
                    WfhHari::query()->create([
                        'kelompok' => $kelompok,
                        'hari' => $namaHari,
                    ]);
                }
            }

            ($this->catatHistori)();
        });
    }
}
