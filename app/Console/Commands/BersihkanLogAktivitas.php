<?php

namespace App\Console\Commands;

use App\Models\LogAktivitas;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Menghapus log aktivitas yang melewati masa simpan.
 *
 * Dijadwalkan harian, tetapi bisa dijalankan manual dengan `--hari` untuk
 * membersihkan lebih awal atau mencoba tanpa menghapus (0 = lewati).
 */
class BersihkanLogAktivitas extends Command
{
    /**
     * @var string
     */
    protected $signature = 'log:bersihkan {--hari= : Simpan log selama N hari (0 = jangan hapus)}';

    /**
     * @var string
     */
    protected $description = 'Hapus log aktivitas yang melewati masa simpan';

    public function handle(): int
    {
        $hari = (int) ($this->option('hari') ?? config('log_aktivitas.simpan_hari', 365));

        if ($hari <= 0) {
            $this->info('Masa simpan 0: log tidak dihapus.');

            return self::SUCCESS;
        }

        $batas = CarbonImmutable::now()->subDays($hari);
        $jumlah = LogAktivitas::query()->where('created_at', '<', $batas)->delete();

        $this->info("{$jumlah} log lebih lama dari {$hari} hari dihapus.");

        return self::SUCCESS;
    }
}
