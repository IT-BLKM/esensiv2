<?php

namespace App\Http\Controllers\Admin;

use App\Actions\KonfigurasiJamKerja\UpdateKonfigurasiJamKerjaAction;
use App\Actions\Pengaturan\AmbilLokasiKantorAction;
use App\Actions\Pengaturan\SimpanLokasiKantorAction;
use App\Actions\Wfh\AmbilPengaturanWfhAction;
use App\Actions\Wfh\SimpanPengaturanWfhAction;
use App\Actions\Wfh\TugaskanKelompokWfhMassalAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateKelompokWfhMassalRequest;
use App\Http\Requests\UpdateKonfigurasiJamKerjaRequest;
use App\Http\Requests\UpdateLokasiKantorRequest;
use App\Http\Requests\UpdateWfhRequest;
use App\Models\JamKerja;
use App\Models\KonfigurasiJamKerja;
use App\Models\Pegawai;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class KonfigurasiJamKerjaController extends Controller
{
    public function index(
        AmbilLokasiKantorAction $ambilLokasi,
        AmbilPengaturanWfhAction $ambilPengaturanWfh,
    ): View {
        $this->authorize('viewAny', KonfigurasiJamKerja::class);

        $daftarPegawai = Pegawai::query()
            ->with('konfigurasiJamKerja.jamKerja')
            ->orderBy('nama')
            ->get();

        return view('admin.konfigurasi.index', [
            'daftarHari' => KonfigurasiJamKerja::HARI,
            'lokasi' => $ambilLokasi(),
            'wfh' => $ambilPengaturanWfh(),
            'daftarPegawai' => $daftarPegawai,
            'rekapKelompok' => [
                'A' => $daftarPegawai->filter(
                    fn ($pegawai): bool => in_array('A', [$pegawai->kelompok, $pegawai->kelompok_kedua], true),
                )->count(),
                'B' => $daftarPegawai->filter(
                    fn ($pegawai): bool => in_array('B', [$pegawai->kelompok, $pegawai->kelompok_kedua], true),
                )->count(),
                'kosong' => $daftarPegawai->filter(
                    fn ($pegawai): bool => $pegawai->kelompok === null && $pegawai->kelompok_kedua === null,
                )->count(),
            ],
        ]);
    }

    public function updateLokasi(
        UpdateLokasiKantorRequest $request,
        SimpanLokasiKantorAction $simpan,
    ): RedirectResponse {
        $this->authorize('updateLokasi', KonfigurasiJamKerja::class);

        $simpan($request->validated());

        return redirect()->route('admin.konfigurasi.index')
            ->with('success', 'Lokasi dan radius kantor berhasil disimpan.');
    }

    public function updateWfh(
        UpdateWfhRequest $request,
        SimpanPengaturanWfhAction $simpan,
    ): RedirectResponse {
        $this->authorize('updateLokasi', KonfigurasiJamKerja::class);

        $simpan($request->validated());

        return redirect()->route('admin.konfigurasi.index')
            ->with('success', 'Pengaturan rolling WFH berhasil disimpan.');
    }

    /**
     * Penugasan kelompok WFH massal (#187): memindahkan banyak pegawai ke
     * kelompok A/B atau mengosongkan kelompoknya dalam satu kali aksi,
     * tanpa membuka halaman edit pegawai satu per satu.
     */
    public function updateKelompokMassal(
        UpdateKelompokWfhMassalRequest $request,
        TugaskanKelompokWfhMassalAction $tugaskan,
    ): RedirectResponse {
        $this->authorize('update', KonfigurasiJamKerja::class);

        $data = $request->validated();
        $jumlah = $tugaskan($data['pegawai_ids'], $data['kelompok']);

        $label = match ($data['kelompok']) {
            'A' => 'Kelompok A',
            'B' => 'Kelompok B',
            'AB' => 'Kelompok A + B',
            default => 'kosongkan kelompoknya',
        };

        return redirect()->route('admin.konfigurasi.index')
            ->with('success', "{$jumlah} pegawai berhasil dipindahkan ke {$label}.");
    }

    public function edit(Pegawai $pegawai): View
    {
        $this->authorize('update', KonfigurasiJamKerja::class);

        return view('admin.konfigurasi.edit', [
            'daftarHari' => KonfigurasiJamKerja::HARI,
            'pegawai' => $pegawai,
            'jadwal' => $pegawai->konfigurasiJamKerja()->with('jamKerja')->get()->keyBy('hari'),
            'daftarJamKerja' => JamKerja::query()->orderBy('kode')->get(),
        ]);
    }

    public function update(
        UpdateKonfigurasiJamKerjaRequest $request,
        Pegawai $pegawai,
        UpdateKonfigurasiJamKerjaAction $update,
    ): RedirectResponse {
        $this->authorize('update', KonfigurasiJamKerja::class);

        $jumlahHari = $update($pegawai, $request->validated()['jadwal']);

        return redirect()->route('admin.konfigurasi.edit', $pegawai)
            ->with('success', "Jadwal jam kerja {$pegawai->nama} berhasil disimpan ({$jumlahHari} hari).");
    }
}
