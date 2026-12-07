<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * Status kunci periode payroll TUKIN per bulan.
 *
 * Saat terkunci, presensi dan approval pengajuan pada bulan tersebut ditolak
 * agar angka TUKIN tidak berubah setelah difinalisasi. Koreksi TUKIN tetap
 * boleh dilakukan lewat jalur audit `tukin_koreksi`.
 */
class TukinPeriode extends Model
{
    protected $table = 'tukin_periode';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'tahun',
        'bulan',
        'terkunci',
        'dikunci_oleh',
        'dikunci_pada',
        'dibuka_oleh',
        'dibuka_pada',
        'catatan',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tahun' => 'integer',
            'bulan' => 'integer',
            'terkunci' => 'boolean',
            'dikunci_pada' => 'datetime',
            'dibuka_pada' => 'datetime',
        ];
    }

    public function dikunciOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dikunci_oleh');
    }

    public function dibukaOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuka_oleh');
    }

    public static function terkunci(int $tahun, int $bulan): bool
    {
        return static::query()
            ->where('tahun', $tahun)
            ->where('bulan', $bulan)
            ->where('terkunci', true)
            ->exists();
    }

    public static function adaTerkunciDalamRentang(CarbonInterface $mulai, CarbonInterface $selesai): bool
    {
        $bulan = $mulai->copy()->startOfMonth();
        $akhir = $selesai->copy()->startOfMonth();

        while ($bulan->lte($akhir)) {
            if (static::terkunci($bulan->year, $bulan->month)) {
                return true;
            }

            $bulan = $bulan->addMonth();
        }

        return false;
    }

    /**
     * Pastikan baris periode ada lalu kunci untuk transaksi berjalan.
     *
     * Baris yang sama menjadi mutex antara penyimpanan presensi dan
     * penguncian periode: pengecekan `terkunci` di luar transaksi saja tidak
     * cukup karena admin bisa mengunci di antara cek dan insert.
     */
    public static function kunci(int $tahun, int $bulan): self
    {
        DB::table('tukin_periode')->insertOrIgnore([
            'tahun' => $tahun,
            'bulan' => $bulan,
            'terkunci' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return static::query()
            ->where('tahun', $tahun)
            ->where('bulan', $bulan)
            ->lockForUpdate()
            ->firstOrFail();
    }

    /**
     * Kunci semua baris periode dalam rentang, urut dari bulan paling awal
     * agar urutan penguncian selalu sama dan tidak deadlock.
     */
    public static function kunciRentang(CarbonInterface $mulai, CarbonInterface $selesai): void
    {
        $bulan = $mulai->copy()->startOfMonth();
        $akhir = $selesai->copy()->startOfMonth();

        while ($bulan->lte($akhir)) {
            static::kunci((int) $bulan->year, (int) $bulan->month);
            $bulan = $bulan->addMonth();
        }
    }
}
