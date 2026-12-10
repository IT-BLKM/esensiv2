<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Keanggotaan pegawai pada kelompok rolling WFH untuk satu rentang tanggal.
 *
 * Baris dengan `sampai` NULL berlaku sampai sekarang. Riwayat lama sengaja
 * tidak dihapus agar perhitungan tanggal lampau tetap memakai keanggotaan
 * yang berlaku saat itu.
 */
class PegawaiWfhKelompok extends Model
{
    /**
     * Nama tabel eksplisit sesuai spesifikasi Database Esensi.
     */
    protected $table = 'pegawai_wfh_kelompok';

    /**
     * Tabel keanggotaan tidak memakai timestamp.
     */
    public $timestamps = false;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'id_pegawai',
        'kelompok',
        'mulai',
        'sampai',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'mulai' => 'date',
            'sampai' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Pegawai, $this>
     */
    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'id_pegawai');
    }
}
