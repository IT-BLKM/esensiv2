<?php

namespace App\Models;

use Database\Factories\PengajuanFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pengajuan extends Model
{
    /** @use HasFactory<PengajuanFactory> */
    use HasFactory;

    public const MODE_DL_FULL = 'full';

    public const MODE_DL_SETENGAH = 'setengah';

    /**
     * Nama tabel eksplisit sesuai spesifikasi Database Esensi.
     */
    protected $table = 'pengajuan';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'id_pegawai',
        'id_cuti',
        'id_pengajuan_induk',
        'tanggal_mulai',
        'tanggal_berakhir',
        'jenis',
        'rawat_inap',
        'mode_dl',
        'keterangan',
        'lampiran',
        'status',
        'disetujui_oleh',
        'disetujui_pada',
        'catatan',
        'ditangguhkan_pada',
        'alasan_tangguh',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rawat_inap' => 'boolean',
            'ditangguhkan_pada' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Pegawai, $this>
     */
    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'id_pegawai');
    }

    /**
     * Label jenis pengajuan untuk daftar/detail. Cuti Sakit memakai nama
     * master C05 dan menambahkan penanda rawat inap bila relevan.
     */
    public function labelJenis(): string
    {
        return match ($this->jenis) {
            'cuti' => ((string) ($this->cuti->nama ?? 'Cuti')).($this->rawat_inap ? ' (rawat inap)' : ''),
            'sakit' => 'Sakit',
            'dl' => $this->mode_dl === self::MODE_DL_SETENGAH
                ? 'Dinas Luar (Setengah)'
                : 'Dinas Luar (Penuh)',
            default => ucfirst($this->jenis),
        };
    }

    /**
     * Jenis cuti untuk pengajuan `jenis=cuti` (null untuk sakit/dl).
     *
     * @return BelongsTo<Cuti, $this>
     */
    public function cuti(): BelongsTo
    {
        return $this->belongsTo(Cuti::class, 'id_cuti');
    }

    /**
     * Admin yang menyetujui/menolak pengajuan.
     */
    public function penyetuju(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disetujui_oleh');
    }

    /**
     * Pengajuan C03 yang memicu pemotongan ini (null untuk pengajuan biasa).
     *
     * @return BelongsTo<Pengajuan, $this>
     */
    public function induk(): BelongsTo
    {
        return $this->belongsTo(self::class, 'id_pengajuan_induk');
    }

    /**
     * Pengajuan C01 internal hasil pemotongan C03 > 5 hari (issue #174).
     *
     * @return HasMany<Pengajuan, $this>
     */
    public function anak(): HasMany
    {
        return $this->hasMany(self::class, 'id_pengajuan_induk');
    }

    /**
     * Pengajuan C01 buatan otomatis dari pemotongan C03, bukan pengajuan
     * yang diajukan pegawai.
     */
    public function adalahPotonganC03(): bool
    {
        return $this->id_pengajuan_induk !== null;
    }

    /**
     * Batasi query ke data pegawai yang sedang login. Dipakai Action setelah
     * policy `viewAny` lolos; admin sengaja tidak memakai scope ini.
     */
    #[Scope]
    protected function milikSaya(Builder $query, User $user): Builder
    {
        return $query->where('id_pegawai', $user->pegawai?->id ?? 0);
    }
}
