<?php

namespace App\Http\Controllers\Admin;

use App\Actions\KonfigurasiJamKerja\UpdateKonfigurasiJamKerjaAction;
use App\Actions\Pengaturan\AmbilBatasAkhirPulangAction;
use App\Actions\Pengaturan\AmbilLokasiKantorAction;
use App\Actions\Pengaturan\HapusLokasiKantorAction;
use App\Actions\Pengaturan\SimpanLokasiKantorAction;
use App\Actions\Wfh\AmbilPengaturanWfhAction;
use App\Actions\Wfh\CatatLogJadwalWfhAction;
use App\Actions\Wfh\SimpanJadwalWfhAction;
use App\Actions\Wfh\SimpanPengaturanWfhAction;
use App\Actions\Wfh\SimpanPolaWfhAction;
use App\Actions\Wfh\TentukanShiftEfektifAction;
use App\Actions\Wfh\TugaskanKelompokWfhMassalAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreJadwalWfhRequest;
use App\Http\Requests\UpdateBatasAkhirPulangRequest;
use App\Http\Requests\UpdateKelompokWfhMassalRequest;
use App\Http\Requests\UpdateKonfigurasiJamKerjaRequest;
use App\Http\Requests\UpdateLokasiKantorRequest;
use App\Http\Requests\UpdatePolaWfhRequest;
use App\Http\Requests\UpdateWfhRequest;
use App\Models\JamKerja;
use App\Models\KonfigurasiJamKerja;
use App\Models\LokasiKantor;
use App\Models\Pegawai;
use App\Models\Pengaturan;
use App\Models\User;
use App\Models\WfhJadwal;
use App\Models\WfhJadwalLog;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class KonfigurasiJamKerjaController extends Controller
{
    public function index(
        AmbilLokasiKantorAction $ambilLokasi,
        AmbilPengaturanWfhAction $ambilPengaturanWfh,
        AmbilBatasAkhirPulangAction $ambilBatasAkhirPulang,
    ): View {
        $this->authorize('viewAny', KonfigurasiJamKerja::class);

        $daftarPegawai = Pegawai::query()
            ->with(['konfigurasiJamKerja.jamKerja', 'kelompokWfh'])
            ->orderBy('nama')
            ->get();

        $wfh = $ambilPengaturanWfh();

        // Kelompok yang berlaku sekarang (baris riwayat tanpa `sampai`).
        $anggotaKelompok = $daftarPegawai->mapWithKeys(fn (Pegawai $pegawai): array => [
            $pegawai->id => $pegawai->kelompokWfh
                ->filter(fn ($baris): bool => $baris->sampai === null)
                ->pluck('kelompok')
                ->values()
                ->all(),
        ]);

        $rekapKelompok = collect($wfh['semua_grup'])->mapWithKeys(
            fn (string $kode): array => [
                $kode => $anggotaKelompok->filter(
                    fn (array $kodePegawai): bool => in_array($kode, $kodePegawai, true),
                )->count(),
            ],
        )->all();

        $rekapKelompok['kosong'] = $anggotaKelompok->filter(
            fn (array $kodePegawai): bool => $kodePegawai === [],
        )->count();

        $jadwalWfh = WfhJadwal::query()
            ->orderBy('tanggal')
            ->orderBy('kelompok')
            ->get();

        /*
         * Pemakaian per kelompok (pegawai aktif + jadwal per tanggal) dipakai
         * halaman untuk memperingatkan admin saat sebuah kelompok dihapus dari
         * daftar. Kode yang sudah tidak terdaftar tetap dihitung agar sisa
         * penugasan lama bisa dibersihkan.
         */
        $jumlahAnggota = [];

        foreach ($daftarPegawai as $pegawai) {
            foreach ($pegawai->kelompokWfh as $baris) {
                if ($baris->sampai === null) {
                    $kode = (string) $baris->kelompok;
                    $jumlahAnggota[$kode] = ($jumlahAnggota[$kode] ?? 0) + 1;
                }
            }
        }

        $jumlahJadwal = [];

        foreach ($jadwalWfh as $jadwal) {
            $kode = (string) $jadwal->kelompok;
            $jumlahJadwal[$kode] = ($jumlahJadwal[$kode] ?? 0) + 1;
        }

        $kelompokTerpakai = array_values(array_unique([
            ...$wfh['semua_grup'],
            ...array_keys($jumlahAnggota),
        ]));
        sort($kelompokTerpakai);

        $pemakaianKelompok = [];

        foreach ($kelompokTerpakai as $kode) {
            $pemakaianKelompok[$kode] = [
                'anggota' => $jumlahAnggota[$kode] ?? 0,
                'jadwal' => $jumlahJadwal[$kode] ?? 0,
            ];
        }

        $masterWfh = JamKerja::query()
            ->whereIn('kode', [
                TentukanShiftEfektifAction::KODE_SHIFT_WFH,
                TentukanShiftEfektifAction::KODE_SHIFT_KANTOR,
            ])
            ->get()
            ->keyBy('kode');

        return view('admin.konfigurasi.index', [
            'daftarHari' => KonfigurasiJamKerja::HARI,
            'lokasi' => $ambilLokasi(),
            'wfh' => $wfh,
            'batasAkhirPulang' => $ambilBatasAkhirPulang(),
            'shiftWfh' => $masterWfh->get(TentukanShiftEfektifAction::KODE_SHIFT_WFH),
            'shiftKantor' => $masterWfh->get(TentukanShiftEfektifAction::KODE_SHIFT_KANTOR),
            'jadwalWfh' => $jadwalWfh,
            'logJadwalWfh' => WfhJadwalLog::query()
                ->orderByDesc('id')
                ->limit(10)
                ->get(),
            'daftarPegawai' => $daftarPegawai,
            'anggotaKelompok' => $anggotaKelompok,
            'rekapKelompok' => $rekapKelompok,
            'kelompokTerpakai' => $kelompokTerpakai,
            'pemakaianKelompok' => $pemakaianKelompok,
        ]);
    }

    public function updateBatasAkhirPulang(UpdateBatasAkhirPulangRequest $request): RedirectResponse
    {
        $this->authorize('update', KonfigurasiJamKerja::class);

        $nilai = (string) ($request->validated('batas_akhir_pulang') ?? '');

        Pengaturan::simpan(AmbilBatasAkhirPulangAction::KUNCI, $nilai);

        return redirect()->route('admin.konfigurasi.index')
            ->with('success', $nilai === ''
                ? 'Batas jam terakhir absen pulang dikosongkan; aturan bawaan target pulang + 60 menit berlaku.'
                : "Batas jam terakhir absen pulang disimpan: {$nilai}.");
    }

    public function updateLokasi(
        UpdateLokasiKantorRequest $request,
        LokasiKantor $lokasiKantor,
        SimpanLokasiKantorAction $simpan,
    ): RedirectResponse {
        $this->authorize('updateLokasi', KonfigurasiJamKerja::class);

        $simpan($request->validated(), $lokasiKantor);

        return redirect()->route('admin.konfigurasi.index')
            ->with('success', 'Lokasi dan radius kantor berhasil disimpan.');
    }

    public function storeLokasi(
        UpdateLokasiKantorRequest $request,
        SimpanLokasiKantorAction $simpan,
    ): RedirectResponse {
        $this->authorize('updateLokasi', KonfigurasiJamKerja::class);

        $lokasi = $simpan($request->validated());

        return redirect()->route('admin.konfigurasi.index')
            ->with('success', "Lokasi {$lokasi->nama} berhasil ditambahkan.");
    }

    public function destroyLokasi(
        LokasiKantor $lokasiKantor,
        HapusLokasiKantorAction $hapus,
    ): RedirectResponse {
        $this->authorize('updateLokasi', KonfigurasiJamKerja::class);

        $berhasil = $hapus($lokasiKantor);

        return redirect()->route('admin.konfigurasi.index')
            ->with($berhasil ? 'success' : 'error', $berhasil
                ? 'Lokasi kantor berhasil dihapus.'
                : 'Lokasi terakhir tidak boleh dihapus.');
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
     * Penugasan kelompok WFH massal (#187): menambah, mengganti, atau
     * melepas kelompok banyak pegawai dalam satu kali aksi, tanpa membuka
     * halaman edit pegawai satu per satu.
     */
    public function updateKelompokMassal(
        UpdateKelompokWfhMassalRequest $request,
        TugaskanKelompokWfhMassalAction $tugaskan,
    ): RedirectResponse {
        $this->authorize('update', KonfigurasiJamKerja::class);

        $data = $request->validated();
        $mode = (string) $data['mode'];
        $kelompok = $data['kelompok'] ?? [];
        $jumlah = $tugaskan($data['pegawai_ids'], $kelompok, $mode);

        $pesan = match ($mode) {
            TugaskanKelompokWfhMassalAction::MODE_TAMBAH => "{$jumlah} pegawai ditambahkan ke kelompok ".implode(' + ', $kelompok).'.',
            TugaskanKelompokWfhMassalAction::MODE_LEPAS => "{$jumlah} pegawai dilepas dari semua kelompoknya.",
            default => "{$jumlah} pegawai dipindahkan ke kelompok ".implode(' + ', $kelompok).'.',
        };

        return redirect()->route('admin.konfigurasi.index')
            ->with('success', $pesan);
    }

    public function updatePola(
        UpdatePolaWfhRequest $request,
        SimpanPolaWfhAction $simpan,
    ): RedirectResponse {
        $this->authorize('update', KonfigurasiJamKerja::class);

        $simpan($request->validated('pola', []));

        return redirect()->route('admin.konfigurasi.index')
            ->with('success', 'Pola hari WFH berhasil disimpan.');
    }

    public function storeJadwalWfh(
        StoreJadwalWfhRequest $request,
        SimpanJadwalWfhAction $simpan,
        CatatLogJadwalWfhAction $catatLog,
    ): RedirectResponse {
        $this->authorize('update', KonfigurasiJamKerja::class);

        /** @var User $admin */
        $admin = $request->user();
        $jadwal = $simpan($request->validated());

        if ($jadwal->wasRecentlyCreated) {
            ($catatLog)($admin, $jadwal, WfhJadwalLog::AKSI_TAMBAH);
        }

        $pesan = 'Jadwal WFH '.CarbonImmutable::parse((string) $jadwal->tanggal)->format('d-m-Y')." kelompok {$jadwal->kelompok} disimpan.";

        if (CarbonImmutable::parse((string) $jadwal->tanggal)->lt(CarbonImmutable::now((string) config('presensi.zona_waktu', 'Asia/Jakarta'))->startOfDay())) {
            return redirect()->route('admin.konfigurasi.index')->with(
                'warning',
                $pesan.' Tanggal ini sudah lewat: rekap dan TUKIN tanggal tersebut ikut berubah.',
            );
        }

        return redirect()->route('admin.konfigurasi.index')->with('success', $pesan);
    }

    public function destroyJadwalWfh(
        WfhJadwal $jadwalWfh,
        CatatLogJadwalWfhAction $catatLog,
    ): RedirectResponse {
        $this->authorize('update', KonfigurasiJamKerja::class);

        /** @var User $admin */
        $admin = request()->user();
        $lampau = CarbonImmutable::parse((string) $jadwalWfh->tanggal)
            ->lt(CarbonImmutable::now((string) config('presensi.zona_waktu', 'Asia/Jakarta'))->startOfDay());

        ($catatLog)($admin, $jadwalWfh, WfhJadwalLog::AKSI_HAPUS);
        $jadwalWfh->delete();

        if ($lampau) {
            return redirect()->route('admin.konfigurasi.index')->with(
                'warning',
                'Jadwal WFH tanggal lampau dihapus: rekap dan TUKIN tanggal tersebut ikut berubah.',
            );
        }

        return redirect()->route('admin.konfigurasi.index')
            ->with('success', 'Jadwal WFH per tanggal dihapus.');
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
