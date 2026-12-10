<?php

namespace App\Models;

use Database\Factories\LokasiKantorFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Satu titik kantor yang boleh dipakai untuk absen.
 *
 * Validasi radius menerima absen bila koordinat pegawai berada dalam radius
 * salah satu lokasi.
 */
class LokasiKantor extends Model
{
    /** @use HasFactory<LokasiKantorFactory> */
    use HasFactory;

    /**
     * Nama tabel eksplisit sesuai spesifikasi Database Esensi.
     */
    protected $table = 'lokasi_kantor';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'nama',
        'latitude',
        'longitude',
        'radius',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'radius' => 'integer',
        ];
    }
}
