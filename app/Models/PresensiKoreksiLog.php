<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Jejak audit koreksi presensi manual dari area koreksi admin.
 */
class PresensiKoreksiLog extends Model
{
    public const AKSI_TAMBAH = 'tambah';

    public const AKSI_UBAH = 'ubah';

    public const AKSI_HAPUS = 'hapus';

    public const KOLOM_AUDIT = [
        'id',
        'id_pegawai',
        'id_jam_kerja',
        'id_pengajuan',
        'tgl_presensi',
        'jam_masuk',
        'jam_keluar',
        'foto_masuk',
        'foto_keluar',
        'koordinat_masuk',
        'koordinat_keluar',
        'status',
    ];

    /**
     * Log tidak pernah diubah setelah ditulis.
     */
    public const UPDATED_AT = null;

    /**
     * Nama tabel eksplisit sesuai spesifikasi Database Esensi.
     */
    protected $table = 'presensi_koreksi_log';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'id_admin',
        'admin_nama',
        'id_presensi',
        'aksi',
        'data_lama',
        'data_baru',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'data_lama' => 'array',
            'data_baru' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * Admin yang melakukan koreksi.
     *
     * @return BelongsTo<User, $this>
     */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_admin');
    }

    /**
     * Presensi yang dikoreksi; NULL bila baris presensinya sudah dihapus.
     *
     * @return BelongsTo<Presensi, $this>
     */
    public function presensi(): BelongsTo
    {
        return $this->belongsTo(Presensi::class, 'id_presensi');
    }
}
