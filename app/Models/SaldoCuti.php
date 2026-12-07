<?php

namespace App\Models;

use Database\Factories\SaldoCutiFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SaldoCuti extends Model
{
    /** @use HasFactory<SaldoCutiFactory> */
    use HasFactory;

    public const SUMBER_ETL = 'etl';

    public const SUMBER_ADMIN = 'admin';

    public const SUMBER_ROLLOVER = 'rollover';

    public const SUMBER_DITANGGUHKAN = 'ditangguhkan';

    public const SUMBER_MANUAL = 'manual';

    /**
     * Nama tabel eksplisit sesuai spesifikasi Database Esensi.
     */
    protected $table = 'saldo_cuti';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'id_pegawai',
        'id_cuti',
        'tahun_sumber',
        'saldo',
        'ditangguhkan',
        'sumber',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ditangguhkan' => 'boolean',
        ];
    }
}
