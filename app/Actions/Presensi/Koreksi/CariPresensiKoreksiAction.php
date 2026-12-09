<?php

namespace App\Actions\Presensi\Koreksi;

use App\Models\Presensi;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Daftar presensi untuk area koreksi admin, dengan filter yang aman dari
 * konkatenasi input (seluruh nilai lewat binding Eloquent).
 */
class CariPresensiKoreksiAction
{
    /**
     * @param  array{q?: string|null, dari?: string|null, sampai?: string|null, status?: string|null}  $filter
     * @return LengthAwarePaginator<int, Presensi>
     */
    public function __invoke(array $filter): LengthAwarePaginator
    {
        $kataKunci = trim((string) ($filter['q'] ?? ''));

        return Presensi::query()
            ->with([
                'pegawai:id,nama,nip',
                'jamKerja:id,kode,nama',
            ])
            ->when($kataKunci !== '', function ($query) use ($kataKunci): void {
                $query->whereHas('pegawai', function ($sub) use ($kataKunci): void {
                    $sub->where('nama', 'like', '%'.$kataKunci.'%')
                        ->orWhere('nip', 'like', '%'.$kataKunci.'%');
                });
            })
            ->when(($filter['dari'] ?? null) !== null, fn ($query) => $query->whereDate('tgl_presensi', '>=', $filter['dari']))
            ->when(($filter['sampai'] ?? null) !== null, fn ($query) => $query->whereDate('tgl_presensi', '<=', $filter['sampai']))
            ->when(($filter['status'] ?? null) !== null, fn ($query) => $query->where('status', $filter['status']))
            ->orderByDesc('tgl_presensi')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();
    }
}
