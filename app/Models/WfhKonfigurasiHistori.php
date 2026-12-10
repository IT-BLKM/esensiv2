<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Riwayat konfigurasi rolling WFH yang berlaku sejak suatu tanggal.
 *
 * Baris terbaru dengan `berlaku_mulai <= tanggal` adalah konfigurasi yang
 * dipakai untuk menghitung tanggal itu, sehingga mengubah pengaturan hari ini
 * tidak mengubah laporan lampau.
 */
class WfhKonfigurasiHistori extends Model
{
    public const UPDATED_AT = null;

    /**
     * Nama tabel eksplisit sesuai spesifikasi Database Esensi.
     */
    protected $table = 'wfh_konfigurasi_histori';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'berlaku_mulai',
        'aktif',
        'minggu_acuan',
        'kelompok_acuan',
        'grup',
        'pola',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'berlaku_mulai' => 'date',
            'aktif' => 'boolean',
            'minggu_acuan' => 'date',
            'pola' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
