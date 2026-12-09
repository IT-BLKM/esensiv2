<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Presensi\Koreksi\BukaKoreksiPresensiAction;
use App\Actions\Presensi\Koreksi\CariPresensiKoreksiAction;
use App\Actions\Presensi\Koreksi\HapusPresensiKoreksiAction;
use App\Actions\Presensi\Koreksi\SimpanPresensiKoreksiAction;
use App\Http\Controllers\Controller;
use App\Http\Middleware\PastikanKoreksiPresensiTerbuka;
use App\Http\Requests\BukaKoreksiPresensiRequest;
use App\Http\Requests\StorePresensiKoreksiRequest;
use App\Http\Requests\UpdatePresensiKoreksiRequest;
use App\Models\JamKerja;
use App\Models\Pegawai;
use App\Models\Presensi;
use App\Models\PresensiKoreksiLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Area koreksi presensi manual yang tersembunyi dari menu.
 *
 * Tiga lapis penjagaan: role admin (route), password akun admin yang diminta
 * ulang (middleware koreksi-presensi), dan audit log setiap perubahan.
 */
class PresensiKoreksiController extends Controller
{
    public function unlock(): View
    {
        return view('admin.presensi-koreksi.unlock');
    }

    public function unlockStore(
        BukaKoreksiPresensiRequest $request,
        BukaKoreksiPresensiAction $buka,
    ): RedirectResponse {
        $sampai = $buka($this->admin($request), (string) $request->validated('password'));

        $request->session()->put(PastikanKoreksiPresensiTerbuka::SESSION_KEY, $sampai);

        return redirect()->route('admin.presensi-koreksi.index')
            ->with('success', 'Koreksi presensi dibuka untuk '.(int) config('presensi.koreksi_menit', 20).' menit.');
    }

    public function lock(Request $request): RedirectResponse
    {
        $request->session()->forget(PastikanKoreksiPresensiTerbuka::SESSION_KEY);

        return redirect()->route('admin.dashboard')
            ->with('success', 'Koreksi presensi dikunci.');
    }

    public function index(Request $request, CariPresensiKoreksiAction $cari): View
    {
        return view('admin.presensi-koreksi.index', [
            'presensi' => $cari($request->only(['q', 'dari', 'sampai', 'status'])),
            'riwayat' => PresensiKoreksiLog::query()
                ->with('admin:id,nama')
                ->latest('id')
                ->limit(10)
                ->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.presensi-koreksi.create', $this->pilihan());
    }

    public function store(
        StorePresensiKoreksiRequest $request,
        SimpanPresensiKoreksiAction $simpan,
    ): RedirectResponse {
        $presensi = $simpan($this->admin($request), $request->validated());

        return redirect()->route('admin.presensi-koreksi.index')
            ->with('success', "Presensi tanggal {$presensi->tgl_presensi} berhasil ditambahkan.");
    }

    public function edit(Presensi $presensi): View
    {
        return view('admin.presensi-koreksi.edit', [
            'presensi' => $presensi->load(['pegawai:id,nama,nip', 'jamKerja:id,kode,nama']),
            ...$this->pilihan(),
        ]);
    }

    public function update(
        UpdatePresensiKoreksiRequest $request,
        Presensi $presensi,
        SimpanPresensiKoreksiAction $simpan,
    ): RedirectResponse {
        $simpan($this->admin($request), $request->validated(), $presensi);

        return redirect()->route('admin.presensi-koreksi.index')
            ->with('success', 'Presensi berhasil diperbarui.');
    }

    public function destroy(
        Request $request,
        Presensi $presensi,
        HapusPresensiKoreksiAction $hapus,
    ): RedirectResponse {
        $hapus($this->admin($request), $presensi);

        return redirect()->route('admin.presensi-koreksi.index')
            ->with('success', 'Presensi berhasil dihapus.');
    }

    /**
     * @return array{daftarPegawai: Collection<int, Pegawai>, daftarShift: Collection<int, JamKerja>}
     */
    private function pilihan(): array
    {
        return [
            'daftarPegawai' => Pegawai::query()->orderBy('nama')->get(['id', 'nama', 'nip']),
            'daftarShift' => JamKerja::query()->orderBy('kode')->get(['id', 'kode', 'nama']),
        ];
    }

    private function admin(Request $request): User
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}
