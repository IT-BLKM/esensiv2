<?php

namespace App\Models;

use Carbon\Carbon;
use Database\Factories\PegawaiFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pegawai extends Model
{
    /** @use HasFactory<PegawaiFactory> */
    use HasFactory;

    /**
     * Nama tabel eksplisit sesuai spesifikasi Database Esensi.
     */
    protected $table = 'pegawai';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'user_id',
        'id_dept',
        'nip',
        'nama',
        'jabatan',
        'tmt',
        'aktif',
        'foto',
        'no_hp',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tmt' => 'date',
            'aktif' => 'boolean',
        ];
    }

    /**
     * Hanya pegawai aktif. Dipakai seluruh query rekap/laporan agar pegawai
     * yang sudah tidak aktif tidak ikut dihitung.
     *
     * @param  Builder<Pegawai>  $query
     * @return Builder<Pegawai>
     */
    public function scopeAktif(Builder $query): Builder
    {
        return $query->where('aktif', true);
    }

    /**
     * Masa kerja sejak TMT sampai hari ini, dalam tahun dan bulan (#175).
     * Null bila TMT belum diisi.
     */
    public function masaKerja(): ?string
    {
        $tmt = $this->getAttribute('tmt');

        if (! $tmt instanceof Carbon) {
            return null;
        }

        $hariIni = now((string) config('presensi.zona_waktu', 'Asia/Jakarta'))->startOfDay();

        if ($tmt->gt($hariIni)) {
            return 'belum dimulai';
        }

        $selisih = $tmt->diff($hariIni);
        $bagian = [];

        if ($selisih->y > 0) {
            $bagian[] = $selisih->y.' tahun';
        }

        if ($selisih->m > 0) {
            $bagian[] = $selisih->m.' bulan';
        }

        return $bagian === [] ? 'kurang dari 1 bulan' : implode(' ', $bagian);
    }

    /**
     * Akun login milik pegawai.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function departemen(): BelongsTo
    {
        return $this->belongsTo(Departemen::class, 'id_dept');
    }

    /**
     * Keanggotaan rolling WFH (bisa lebih dari satu kelompok, ber-tanggal).
     *
     * @return HasMany<PegawaiWfhKelompok, $this>
     */
    public function kelompokWfh(): HasMany
    {
        return $this->hasMany(PegawaiWfhKelompok::class, 'id_pegawai');
    }

    public function pengajuan(): HasMany
    {
        return $this->hasMany(Pengajuan::class, 'id_pegawai');
    }

    public function presensi(): HasMany
    {
        return $this->hasMany(Presensi::class, 'id_pegawai');
    }

    public function konfigurasiJamKerja(): HasMany
    {
        return $this->hasMany(KonfigurasiJamKerja::class, 'id_pegawai');
    }
}
