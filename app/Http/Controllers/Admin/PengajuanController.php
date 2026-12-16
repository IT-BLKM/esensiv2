<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Cuti\HitungSisaCutiAction;
use App\Actions\Pengajuan\ApprovePengajuanAction;
use App\Actions\Pengajuan\BatalkanTangguhanPengajuanAction;
use App\Actions\Pengajuan\CancelApprovalPengajuanAction;
use App\Actions\Pengajuan\CariPengajuanAdminAction;
use App\Actions\Pengajuan\CreatePengajuanAction;
use App\Actions\Pengajuan\DaftarHariKerjaAction;
use App\Actions\Pengajuan\RejectPengajuanAction;
use App\Actions\Pengajuan\TangguhkanPengajuanAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\DaftarPengajuanAdminRequest;
use App\Http\Requests\SetujuiPengajuanRequest;
use App\Http\Requests\StorePengajuanAdminRequest;
use App\Http\Requests\TangguhkanPengajuanRequest;
use App\Http\Requests\TolakPengajuanRequest;
use App\Models\Cuti;
use App\Models\Pegawai;
use App\Models\Pengajuan;
use App\Models\Presensi;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Throwable;

class PengajuanController extends Controller
{
    /**
     * Panel admin pengajuan (issue #39): filter, detail, approve/reject.
     */
    public function index(DaftarPengajuanAdminRequest $request, CariPengajuanAdminAction $cari): View
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', Pengajuan::class);

        $filter = $request->validated();

        // Default actionable view = pending. Kirim ?status= (kosong) untuk semua.
        $status = $request->query->has('status') ? ($filter['status'] ?? null) : 'pending';
        $idPegawai = isset($filter['id_pegawai']) ? (int) $filter['id_pegawai'] : null;
        $tanggalDari = $filter['tanggal_dari'] ?? null;
        $tanggalSampai = $filter['tanggal_sampai'] ?? null;

        return view('admin.pengajuan', [
            'pengajuan' => $cari($user, $status, $idPegawai, $tanggalDari, $tanggalSampai),
            'status' => $status,
            'idPegawai' => $idPegawai,
            'tanggalDari' => $tanggalDari,
            'tanggalSampai' => $tanggalSampai,
            'daftarPegawai' => Pegawai::query()->orderBy('nama')->get(['id', 'nip', 'nama']),
        ]);
    }

    /**
     * Form admin membuat pengajuan atas nama pegawai (issue #104).
     */
    public function create(Request $request, HitungSisaCutiAction $hitungSisaCuti): View
    {
        Gate::authorize('create', Pengajuan::class);

        $idPegawai = $request->integer('id_pegawai') ?: null;
        $daftarPegawai = Pegawai::query()->orderBy('nama')->get(['id', 'nip', 'nama']);
        $pegawai = $idPegawai === null
            ? null
            : $daftarPegawai->firstWhere('id', $idPegawai);

        $cuti = Cuti::query()->orderBy('kode')->get(['id', 'kode', 'nama', 'kuota', 'maks_hari', 'maks_bawa']);
        $tahun = CarbonImmutable::now((string) config('presensi.zona_waktu', 'Asia/Jakarta'))->year;
        $sisa = [];

        if ($pegawai !== null) {
            foreach ($cuti as $item) {
                $sisa[$item->id] = $hitungSisaCuti($pegawai, $item, $tahun);
            }
        }

        return view('admin.pengajuan-create', [
            'daftarPegawai' => $daftarPegawai,
            'idPegawai' => $idPegawai,
            'cuti' => $cuti,
            'sisa' => $sisa,
            'tahunTampil' => $tahun,
            'adaPegawai' => $pegawai !== null,
        ]);
    }

    public function store(
        StorePengajuanAdminRequest $request,
        CreatePengajuanAction $create,
        ApprovePengajuanAction $approve,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validated();
        $pegawai = Pegawai::query()->findOrFail((int) $data['id_pegawai']);
        $langsungSetujui = (bool) ($data['langsung_setujui'] ?? false);
        unset($data['langsung_setujui']);

        $pengajuan = null;

        try {
            /** @var array{pengajuan: Pengajuan, jumlahPresensi: int, jumlahDilewati: int, jumlahDikonversi: int, jumlahDitaatkan: int, pengajuanPotongan: Pengajuan|null} $hasil */
            $hasil = DB::transaction(function () use (
                $create,
                $approve,
                $user,
                $data,
                $pegawai,
                $langsungSetujui,
                &$pengajuan,
            ): array {
                $pengajuan = $create($user, $data, $pegawai);

                if (! $langsungSetujui) {
                    return ['pengajuan' => $pengajuan, 'jumlahPresensi' => 0, 'jumlahDilewati' => 0, 'jumlahDikonversi' => 0, 'pengajuanPotongan' => null];
                }

                return $approve($user, $pengajuan);
            });
        } catch (Throwable $exception) {
            // Lampiran disimpan di disk sebelum transaksi; bersihkan bila
            // persetujuan langsung gagal dan baris pengajuan di-rollback.
            if ($pengajuan !== null && is_string($pengajuan->lampiran) && $pengajuan->lampiran !== '') {
                Storage::disk('local')->delete($pengajuan->lampiran);
            }

            throw $exception;
        }

        $pengajuan = $hasil['pengajuan'];

        if (! $langsungSetujui) {
            return redirect()->route('admin.pengajuan.show', $pengajuan)
                ->with('success', "Pengajuan untuk {$pegawai->nama} berhasil dibuat dan menunggu persetujuan.");
        }

        $pesan = $pengajuan->jenis === 'dl' && $pengajuan->mode_dl === Pengajuan::MODE_DL_SETENGAH
            ? 'Pengajuan Dinas Luar setengah hari dibuat dan langsung disetujui. Pegawai cukup absen sekali pada hari tersebut.'
            : "Pengajuan untuk {$pegawai->nama} dibuat dan langsung disetujui. {$hasil['jumlahPresensi']} baris presensi hari kerja dibuat.";

        $pesan .= $this->pesanHariDilewati($hasil['jumlahDilewati']);
        $pesan .= $this->pesanDikonversi($hasil['jumlahDikonversi']);
        $pesan .= $this->pesanDitaatkan($hasil['jumlahDitaatkan']);
        $pesan .= $this->pesanPotonganC03($hasil['pengajuanPotongan']);

        return redirect()->route('admin.pengajuan.show', $pengajuan)
            ->with('success', $pesan);
    }

    public function show(
        Pengajuan $pengajuan,
        DaftarHariKerjaAction $daftarHariKerja,
        HitungSisaCutiAction $hitungSisaCuti,
    ): View {
        $this->authorize('view', $pengajuan);

        $pengajuan->loadMissing(['pegawai', 'cuti', 'penyetuju', 'induk']);

        $mulai = CarbonImmutable::parse((string) $pengajuan->tanggal_mulai)->startOfDay();
        $selesai = CarbonImmutable::parse((string) $pengajuan->tanggal_berakhir)->startOfDay();

        $hariKerja = $pengajuan->pegawai === null
            ? []
            : ($daftarHariKerja)($pengajuan->pegawai, $mulai, $selesai);

        // Penangguhan (#176): hanya C01 induk yang masih approved dan belum
        // melewati periode berjalan.
        $bolehTangguhkan = $pengajuan->status === 'approved'
            && $pengajuan->jenis === 'cuti'
            && $pengajuan->cuti?->kode === Cuti::KODE_TAHUNAN
            && $pengajuan->id_pengajuan_induk === null
            && $selesai->gte(
                CarbonImmutable::now((string) config('presensi.zona_waktu', 'Asia/Jakarta'))->startOfDay(),
            );

        return view('admin.pengajuan-show', [
            'pengajuan' => $pengajuan,
            'hariKerja' => $hariKerja,
            'bolehTangguhkan' => $bolehTangguhkan,
            'peringatanC03' => $this->peringatanC03($pengajuan, $hariKerja, $hitungSisaCuti),
            'jumlahPresensiTerkait' => Presensi::query()
                ->where('id_pengajuan', $pengajuan->id)
                ->count(),
            'adaLampiran' => $pengajuan->lampiran !== null
                && Storage::disk('local')->exists($pengajuan->lampiran),
        ]);
    }

    public function approve(
        SetujuiPengajuanRequest $request,
        Pengajuan $pengajuan,
        ApprovePengajuanAction $approve,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $hasil = $approve($user, $pengajuan, $request->validated('catatan_setujui'));

        $pesan = $hasil['pengajuan']->jenis === 'dl'
            && $hasil['pengajuan']->mode_dl === Pengajuan::MODE_DL_SETENGAH
                ? 'Pengajuan Dinas Luar setengah hari disetujui. Pegawai cukup absen sekali pada hari tersebut.'
                : "Pengajuan disetujui. {$hasil['jumlahPresensi']} baris presensi hari kerja dibuat.";

        $pesan .= $this->pesanHariDilewati($hasil['jumlahDilewati']);
        $pesan .= $this->pesanDikonversi($hasil['jumlahDikonversi']);
        $pesan .= $this->pesanDitaatkan($hasil['jumlahDitaatkan']);
        $pesan .= $this->pesanPotonganC03($hasil['pengajuanPotongan']);

        return redirect()->route('admin.pengajuan.show', $pengajuan)
            ->with('success', $pesan);
    }

    public function reject(
        TolakPengajuanRequest $request,
        Pengajuan $pengajuan,
        RejectPengajuanAction $reject,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $reject($user, $pengajuan, $request->validated('catatan_tolak'));

        return redirect()->route('admin.pengajuan.show', $pengajuan)
            ->with('success', 'Pengajuan ditolak.');
    }

    public function cancel(
        Request $request,
        Pengajuan $pengajuan,
        CancelApprovalPengajuanAction $cancel,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $hasil = $cancel($user, $pengajuan);

        $pesan = "Persetujuan dibatalkan. {$hasil['jumlahPresensiDihapus']} baris presensi dihapus.";

        if ($hasil['jumlahPresensiDilepas'] > 0) {
            $pesan .= " {$hasil['jumlahPresensiDilepas']} baris presensi DL setengah dilepas dari pengajuan dan tetap tersimpan.";
        }

        return redirect()->route('admin.pengajuan.show', $pengajuan)
            ->with('success', $pesan);
    }

    /**
     * Tangguhkan pengajuan Cuti Tahunan approved (#176): hari cutinya
     * dibawa penuh ke tahun berikutnya lewat saldo ditangguhkan.
     */
    public function tangguhkan(
        TangguhkanPengajuanRequest $request,
        Pengajuan $pengajuan,
        TangguhkanPengajuanAction $tangguhkan,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $hasil = $tangguhkan($user, $pengajuan, (string) $request->validated('alasan'));

        return redirect()->route('admin.pengajuan.show', $pengajuan)
            ->with(
                'success',
                "Pengajuan ditangguhkan. {$hasil['jumlahHari']} hari kerja dibawa penuh ke tahun berikutnya "
                ."dan {$hasil['jumlahPresensiDihapus']} baris presensi dihapus.",
            );
    }

    /**
     * Kembalikan pengajuan yang sedang ditangguhkan ke approved (#176).
     */
    public function batalTangguhan(
        Request $request,
        Pengajuan $pengajuan,
        BatalkanTangguhanPengajuanAction $batalTangguhan,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $hasil = $batalTangguhan($user, $pengajuan);

        return redirect()->route('admin.pengajuan.show', $pengajuan)
            ->with(
                'success',
                "Pengajuan dikembalikan ke status disetujui. {$hasil['jumlahPresensi']} baris presensi hari kerja dibuat ulang.",
            );
    }

    /**
     * Peringatan pemotongan Cuti Tahunan untuk pengajuan C03 yang melebihi
     * batasnya (#174). Hanya untuk pengajuan yang masih menunggu; setelah
     * disetujui pemecahannya sudah dilakukan.
     *
     * @param  list<array{id_jam_kerja: int|null, tanggal: string}>  $hariKerja
     * @return array{batas: int, kelebihan: int, sisaTahunan: int, mencukupi: bool}|null
     */
    private function peringatanC03(
        Pengajuan $pengajuan,
        array $hariKerja,
        HitungSisaCutiAction $hitungSisaCuti,
    ): ?array {
        $cuti = $pengajuan->cuti;
        $pegawai = $pengajuan->pegawai;

        if ($pengajuan->status !== 'pending'
            || $pengajuan->jenis !== 'cuti'
            || $cuti === null
            || $cuti->kode !== Cuti::KODE_ALASAN_PENTING
            || $pegawai === null) {
            return null;
        }

        $batas = $cuti->maks_hari === null ? null : max(0, (int) $cuti->maks_hari);

        if ($batas === null || count($hariKerja) <= $batas) {
            return null;
        }

        $kelebihan = count($hariKerja) - $batas;
        $tahun = CarbonImmutable::parse((string) $pengajuan->tanggal_mulai)->year;
        $cutiTahunan = Cuti::query()->where('kode', Cuti::KODE_TAHUNAN)->first();
        $sisaTahunan = $cutiTahunan === null
            ? 0
            : (int) ($hitungSisaCuti($pegawai, $cutiTahunan, $tahun)['totalTersedia'] ?? 0);

        return [
            'batas' => $batas,
            'kelebihan' => $kelebihan,
            'sisaTahunan' => $sisaTahunan,
            'mencukupi' => $kelebihan <= $sisaTahunan,
        ];
    }

    /**
     * Sambungan pesan sukses approve bila ada pemecahan C03 ke C01 (#174).
     */
    private function pesanPotonganC03(?Pengajuan $pengajuanPotongan): string
    {
        if ($pengajuanPotongan === null) {
            return '';
        }

        return " Pemotongan Cuti Tahunan dicatat pada pengajuan #{$pengajuanPotongan->id}.";
    }

    private function pesanHariDilewati(int $jumlah): string
    {
        return $jumlah > 0
            ? " {$jumlah} hari dilewati karena sudah ada presensi."
            : '';
    }

    private function pesanDikonversi(int $jumlah): string
    {
        return $jumlah > 0
            ? " {$jumlah} baris presensi parsial dikonversi menjadi status pengajuan."
            : '';
    }

    private function pesanDitaatkan(int $jumlah): string
    {
        return $jumlah > 0
            ? " {$jumlah} baris presensi yang sudah ada ditautkan ke pengajuan DL setengah."
            : '';
    }
}
