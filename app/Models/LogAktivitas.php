<?php

namespace App\Models;

use Database\Factories\LogAktivitasFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu baris jejak aktivitas pengguna di aplikasi.
 *
 * Baris ditulis oleh middleware CatatAktivitas dan sengaja tidak pernah
 * diubah setelah dibuat. Nama serta role akun disimpan sebagai snapshot agar
 * log tetap bisa dibaca setelah akunnya dihapus.
 */
class LogAktivitas extends Model
{
    /** @use HasFactory<LogAktivitasFactory> */
    use HasFactory;

    /**
     * Log tidak pernah diubah setelah ditulis.
     */
    public const UPDATED_AT = null;

    /**
     * Nama tabel eksplisit sesuai konvensi model lain.
     */
    protected $table = 'log_aktivitas';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'id_user',
        'nama_akun',
        'role_akun',
        'modul',
        'aksi',
        'deskripsi',
        'metode',
        'rute',
        'url',
        'ip',
        'user_agent',
        'perangkat',
        'sistem_operasi',
        'peramban',
        'status_http',
        'properti',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'properti' => 'array',
            'status_http' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /**
     * Akun pelaku; NULL bila akun sudah dihapus atau aktivitas dilakukan tamu.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user');
    }
}
