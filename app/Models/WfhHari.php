<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Hari kerja yang dipakai satu kelompok WFH.
 *
 * Tidak ada baris untuk suatu kelompok berarti WFH berlaku pada semua hari
 * yang punya shift (perilaku lama). Baris yang ada membatasi WFH ke hari
 * tersebut, mis. hanya Senin dan Kamis.
 */
class WfhHari extends Model
{
    /**
     * Nama tabel eksplisit sesuai spesifikasi Database Esensi.
     */
    protected $table = 'wfh_hari';

    /**
     * Tabel pola hari tidak memakai timestamp.
     */
    public $timestamps = false;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'kelompok',
        'hari',
    ];
}
