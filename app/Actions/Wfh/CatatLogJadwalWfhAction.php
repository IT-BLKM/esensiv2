<?php

namespace App\Actions\Wfh;

use App\Models\User;
use App\Models\WfhJadwal;
use App\Models\WfhJadwalLog;
use Carbon\CarbonImmutable;

/**
 * Catat perubahan jadwal WFH per tanggal agar dapat diaudit.
 */
class CatatLogJadwalWfhAction
{
    public function __invoke(User $admin, WfhJadwal $jadwal, string $aksi): WfhJadwalLog
    {
        return WfhJadwalLog::query()->create([
            'tanggal' => CarbonImmutable::parse((string) $jadwal->tanggal)->toDateString(),
            'kelompok' => $jadwal->kelompok,
            'aksi' => $aksi,
            'id_admin' => $admin->id,
            'admin_nama' => $admin->nama,
        ]);
    }
}
