<?php

namespace App\Models;

use Database\Factories\CutiFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Cuti extends Model
{
    /** @use HasFactory<CutiFactory> */
    use HasFactory;

    /** Kode jenis cuti yang aturannya khusus di HitungSisaCutiAction. */
    public const KODE_TAHUNAN = 'C01';

    public const KODE_BERSALIN = 'C02';

    public const KODE_ALASAN_PENTING = 'C03';

    public const KODE_BESAR = 'C04';

    public const KODE_SAKIT = 'C05';

    public const KODE_IZIN = 'C06';

    /**
     * Nama tabel eksplisit sesuai spesifikasi Database Esensi.
     */
    protected $table = 'cuti';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'kode',
        'nama',
        'maks_hari',
        'kuota',
        'maks_bawa',
    ];

    public function pengajuan(): HasMany
    {
        return $this->hasMany(Pengajuan::class, 'id_cuti');
    }

    public function saldoCuti(): HasMany
    {
        return $this->hasMany(SaldoCuti::class, 'id_cuti');
    }
}
