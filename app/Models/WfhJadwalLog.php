<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Jejak audit satu perubahan jadwal WFH per tanggal (tambah/hapus).
 */
class WfhJadwalLog extends Model
{
    public const AKSI_TAMBAH = 'tambah';

    public const AKSI_HAPUS = 'hapus';

    public const UPDATED_AT = null;

    protected $table = 'wfh_jadwal_log';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tanggal',
        'kelompok',
        'aksi',
        'id_admin',
        'admin_nama',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_admin');
    }
}
