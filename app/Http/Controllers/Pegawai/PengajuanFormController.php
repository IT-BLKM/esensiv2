<?php

namespace App\Http\Controllers\Pegawai;

use App\Actions\Cuti\HitungSisaCutiAction;
use App\Actions\Pengajuan\CreatePengajuanAction;
use App\Actions\Pengajuan\DeletePengajuanAction;
use App\Actions\Pengajuan\UpdatePengajuanAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\StorePengajuanRequest;
use App\Models\Cuti;
use App\Models\Pegawai;
use App\Models\Pengajuan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Halaman form pengajuan pegawai (issue #36, edit pending #103).
 *
 * Endpoint JSON pegawai.pengajuan.* tetap dipakai oleh histori (#33), jadi
 * controller ini hanya menangani halaman HTML dan pengiriman form.
 */
class PengajuanFormController extends Controller
{
    public function __construct(private readonly HitungSisaCutiAction $hitungSisaCuti) {}

    public function create(Request $request): View
    {
        return $this->form($request);
    }

    public function store(StorePengajuanRequest $request, CreatePengajuanAction $create): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validated();

        $pending = $this->pendingBertabrakan(
            $user->pegawai,
            CarbonImmutable::parse((string) $data['tanggal_mulai']),
            CarbonImmutable::parse((string) $data['tanggal_berakhir']),
        );

        if ($pending !== null) {
            $idTahunan = $this->idCutiTahunan();
            $samaSamaTahunan = $idTahunan !== null
                && $data['jenis'] === 'cuti'
                && (int) ($data['id_cuti'] ?? 0) === $idTahunan
                && $pending->jenis === 'cuti'
                && (int) $pending->id_cuti === $idTahunan;

            return $this->arahkanKePending($pending, $samaSamaTahunan);
        }

        $create($user, $data);

        return redirect()->route('pengajuan.index')
            ->with('success', 'Pengajuan berhasil dikirim dan menunggu persetujuan.');
    }

    public function edit(Request $request, Pengajuan $pengajuan): View
    {
        $this->authorize('update', $pengajuan);

        abort_unless($pengajuan->status === 'pending', 403);

        return $this->form($request, $pengajuan);
    }

    public function cancel(
        Request $request,
        Pengajuan $pengajuan,
        DeletePengajuanAction $delete,
    ): RedirectResponse {
        $this->authorize('delete', $pengajuan);

        /** @var User $user */
        $user = $request->user();
        $delete($user, $pengajuan);

        return redirect()->route('pengajuan.index')
            ->with('success', 'Pengajuan berhasil dibatalkan.');
    }

    public function update(
        StorePengajuanRequest $request,
        Pengajuan $pengajuan,
        UpdatePengajuanAction $update,
    ): RedirectResponse {
        $this->authorize('update', $pengajuan);

        abort_unless($pengajuan->status === 'pending', 403);

        /** @var User $user */
        $user = $request->user();

        $update($user, $pengajuan, $request->validated());

        return redirect()->route('pengajuan.show', $pengajuan)
            ->with('success', 'Pengajuan berhasil diperbarui dan tetap menunggu persetujuan.');
    }

    private function form(Request $request, ?Pengajuan $pengajuan = null): View
    {
        /** @var User $user */
        $user = $request->user();
        $pegawai = $user->pegawai;

        $cuti = Cuti::query()->orderBy('kode')->get(['id', 'kode', 'nama', 'kuota', 'maks_hari', 'maks_bawa']);

        $tahun = CarbonImmutable::now((string) config('presensi.zona_waktu', 'Asia/Jakarta'))->year;
        $oldMulai = $request->old('tanggal_mulai', $pengajuan?->tanggal_mulai);

        if (is_string($oldMulai) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $oldMulai) === 1) {
            $tahun = (int) substr($oldMulai, 0, 4);
        }

        $sisa = [];

        if ($pegawai !== null) {
            foreach ($cuti as $item) {
                $sisa[$item->id] = ($this->hitungSisaCuti)($pegawai, $item, $tahun);
            }
        }

        return view($pengajuan === null ? 'pegawai.pengajuan-create' : 'pegawai.pengajuan-edit', [
            'cuti' => $cuti,
            'sisa' => $sisa,
            'tahunTampil' => $tahun,
            'adaPegawai' => $pegawai !== null,
            'pengajuan' => $pengajuan,
            'pendingTahunan' => $pengajuan === null
                ? $this->pendingTahunanDariInput($pegawai, $request)
                : null,
        ]);
    }

    /**
     * Peringatan C01 pending hanya muncul bila input yang sedang diisi
     * benar-benar bertabrakan tanggalnya (mis. setelah validasi gagal).
     */
    private function pendingTahunanDariInput(?Pegawai $pegawai, Request $request): ?Pengajuan
    {
        $mulai = $request->old('tanggal_mulai');
        $selesai = $request->old('tanggal_berakhir');

        if ($pegawai === null
            || ! is_string($mulai)
            || ! is_string($selesai)
            || preg_match('/^\d{4}-\d{2}-\d{2}$/', $mulai) !== 1
            || preg_match('/^\d{4}-\d{2}-\d{2}$/', $selesai) !== 1) {
            return null;
        }

        return $this->pendingTahunanDariRentang(
            $pegawai,
            CarbonImmutable::parse($mulai),
            CarbonImmutable::parse($selesai),
        );
    }

    /**
     * Peringatan di form hanya untuk C01 pending yang bertabrakan; pengajuan
     * pending jenis lain dijelaskan saat pengiriman.
     */
    private function pendingTahunanDariRentang(
        Pegawai $pegawai,
        CarbonImmutable $mulai,
        CarbonImmutable $selesai,
    ): ?Pengajuan {
        $idTahunan = $this->idCutiTahunan();

        if ($idTahunan === null) {
            return null;
        }

        $pending = $this->pendingBertabrakan($pegawai, $mulai, $selesai);

        return $pending !== null
            && $pending->jenis === 'cuti'
            && (int) $pending->id_cuti === $idTahunan
                ? $pending
                : null;
    }

    /**
     * Arahkan ke pengajuan pending yang bertabrakan. Dua pengajuan untuk hari
     * yang sama tidak mungkin disetujui dua-duanya, jadi lebih baik
     * diselesaikan sekarang daripada ditolak nanti.
     */
    private function arahkanKePending(Pengajuan $pending, bool $samaSamaTahunan): RedirectResponse
    {
        $dari = CarbonImmutable::parse((string) $pending->tanggal_mulai)->format('d/m/Y');
        $sampai = CarbonImmutable::parse((string) $pending->tanggal_berakhir)->format('d/m/Y');

        return redirect()
            ->route($samaSamaTahunan ? 'pengajuan.edit' : 'pengajuan.show', $pending)
            ->with('warning', $samaSamaTahunan
                ? 'Masih ada pengajuan Cuti Tahunan yang menunggu pada rentang tanggal tersebut. Silakan ubah pengajuan itu atau pilih tanggal lain.'
                : "Rentang tanggal ini sudah diajukan sebagai {$pending->labelJenis()} ({$dari} – {$sampai}) yang masih menunggu keputusan. Batalkan atau ubah pengajuan tersebut lebih dulu.");
    }

    /**
     * Pengajuan pending milik pegawai yang rentangnya bertabrakan, apa pun
     * jenisnya. Hanya satu pengajuan per hari yang bisa disetujui, sehingga
     * pengajuan baru pada hari yang sama sebaiknya diselesaikan lewat
     * pengajuan lama (ubah/batalkan) agar tidak ada dua permintaan bertentangan.
     */
    private function pendingBertabrakan(
        ?Pegawai $pegawai,
        CarbonImmutable $mulai,
        CarbonImmutable $selesai,
    ): ?Pengajuan {
        if ($pegawai === null) {
            return null;
        }

        return Pengajuan::query()
            ->where('id_pegawai', $pegawai->id)
            ->where('status', 'pending')
            ->where('tanggal_mulai', '<=', $selesai->toDateString())
            ->where('tanggal_berakhir', '>=', $mulai->toDateString())
            ->orderBy('tanggal_mulai')
            ->orderBy('id')
            ->first();
    }

    private function idCutiTahunan(): ?int
    {
        $id = Cuti::query()->where('kode', Cuti::KODE_TAHUNAN)->value('id');

        return $id === null ? null : (int) $id;
    }
}
