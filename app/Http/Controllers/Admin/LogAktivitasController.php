<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Log\DeteksiPerangkatAction;
use App\Http\Controllers\Controller;
use App\Models\LogAktivitas;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Halaman Log aktivitas: daftar jejak audit seluruh pengguna beserta
 * filter dan halaman detail. Hanya admin (lihat LogAktivitasPolicy).
 */
class LogAktivitasController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', LogAktivitas::class);

        $zonaWaktu = (string) config('presensi.zona_waktu', 'Asia/Jakarta');

        $filter = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'modul' => ['nullable', 'string', 'max:50'],
            'aksi' => ['nullable', 'string', 'max:30'],
            'id_user' => ['nullable', 'integer', 'exists:user,id'],
            'perangkat' => ['nullable', Rule::in(DeteksiPerangkatAction::DAFTAR_PERANGKAT)],
            'dari' => ['nullable', 'date'],
            'sampai' => [
                'nullable',
                'date',
                Rule::when($request->filled('dari'), ['after_or_equal:dari']),
            ],
        ]);

        $log = LogAktivitas::query()
            ->when($filter['q'] ?? null, function (Builder $query, string $q): void {
                $query->where(function (Builder $query) use ($q): void {
                    $query->where('nama_akun', 'like', "%{$q}%")
                        ->orWhere('deskripsi', 'like', "%{$q}%")
                        ->orWhere('rute', 'like', "%{$q}%")
                        ->orWhere('url', 'like', "%{$q}%")
                        ->orWhere('ip', 'like', "%{$q}%");
                });
            })
            ->when($filter['modul'] ?? null, fn (Builder $query, string $modul) => $query->where('modul', $modul))
            ->when($filter['aksi'] ?? null, fn (Builder $query, string $aksi) => $query->where('aksi', $aksi))
            ->when($filter['id_user'] ?? null, fn (Builder $query, int $idUser) => $query->where('id_user', $idUser))
            ->when($filter['perangkat'] ?? null, fn (Builder $query, string $perangkat) => $query->where('perangkat', $perangkat))
            ->when(
                $filter['dari'] ?? null,
                fn (Builder $query, string $tanggal) => $query->where(
                    'created_at',
                    '>=',
                    CarbonImmutable::parse($tanggal, $zonaWaktu)->startOfDay()->utc(),
                ),
            )
            ->when(
                $filter['sampai'] ?? null,
                fn (Builder $query, string $tanggal) => $query->where(
                    'created_at',
                    '<=',
                    CarbonImmutable::parse($tanggal, $zonaWaktu)->endOfDay()->utc(),
                ),
            )
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.log.index', [
            'log' => $log,
            'filter' => $filter,
            'zonaWaktu' => $zonaWaktu,
            'daftarModul' => LogAktivitas::query()->distinct()->orderBy('modul')->pluck('modul'),
            'daftarAksi' => LogAktivitas::query()->distinct()->orderBy('aksi')->pluck('aksi'),
            'daftarPelaku' => User::query()->orderBy('nama')->get(['id', 'nama']),
            'daftarPerangkat' => DeteksiPerangkatAction::DAFTAR_PERANGKAT,
            'masaSimpan' => (int) config('log_aktivitas.simpan_hari', 365),
        ]);
    }

    public function show(LogAktivitas $log): View
    {
        $this->authorize('view', $log);

        return view('admin.log.show', [
            'log' => $log,
            'zonaWaktu' => (string) config('presensi.zona_waktu', 'Asia/Jakarta'),
        ]);
    }
}
