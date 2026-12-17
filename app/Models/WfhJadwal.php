<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Jadwal WFH untuk satu tanggal tertentu.
 *
 * Berbeda dari `wfh_hari` (pola hari dalam minggu yang berulang), baris di
 * sini hanya berlaku pada tanggal tersebut. Bila satu tanggal punya baris,
 * jadwal ini didahulukan dari rolling mingguan: kelompok yang tercantum
 * memakai JWFH, sedangkan pegawai lain memakai shift terjadwalnya.
 */
class WfhJadwal extends Model
{
    /**
     * Nama tabel eksplisit mengikuti konvensi model lain.
     */
    protected $table = 'wfh_jadwal';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'tanggal',
        'kelompok',
    ];

    /**
     * Kode kelompok yang dijadwalkan WFH pada tanggal tersebut.
     *
     * @return list<string>
     */
    public static function kelompokPada(CarbonInterface $tanggal): array
    {
        return static::query()
            ->whereDate('tanggal', $tanggal->format('Y-m-d'))
            ->orderBy('kelompok')
            ->pluck('kelompok')
            ->map(fn (mixed $item): string => (string) $item)
            ->values()
            ->all();
    }
}
