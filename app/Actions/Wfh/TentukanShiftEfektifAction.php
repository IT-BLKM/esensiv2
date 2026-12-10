<?php

namespace App\Actions\Wfh;

use App\Models\JamKerja;
use App\Models\KonfigurasiJamKerja;
use App\Models\Pegawai;
use App\Models\Pengaturan;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Throwable;

/**
 * Tentukan shift efektif pegawai pada satu tanggal (#169).
 *
 * Rolling WFH hanya berlaku bila admin mengaktifkannya dan tanggal acuan
 * sudah diisi. Pegawai berkelompok A/B memakai JWFH pada minggu gilirannya
 * dan JK02 pada minggu lainnya. Shift yang sengaja diabaikan (mis. JK03 untuk
 * akhir pekan) tidak pernah ditimpa. Semua pemakai jadwal — presensi, rekap,
 * TUKIN — harus lewat action ini agar jam yang dipakai konsisten.
 */
class TentukanShiftEfektifAction
{
    public const KODE_SHIFT_KANTOR = 'JK02';

    public const KODE_SHIFT_WFH = 'JWFH';

    /** @var list<string> */
    public const KELOMPOK = ['A', 'B'];

    /** @var array<string, JamKerja|null> */
    private array $shiftCache = [];

    private ?bool $rollingAktifCache = null;

    private bool $mingguAcuanDibaca = false;

    private ?CarbonImmutable $mingguAcuanCache = null;

    private ?string $kelompokAcuanCache = null;

    public function __invoke(Pegawai $pegawai, CarbonInterface $tanggal): ?JamKerja
    {
        return $this->untukBase($pegawai, $tanggal, $this->shiftTerjadwal($pegawai, $tanggal));
    }

    /**
     * Versi untuk pemanggil yang sudah memuat shift terjadwal (menghindari
     * query ulang di loop rekap/TUKIN).
     */
    public function untukBase(Pegawai $pegawai, CarbonInterface $tanggal, ?JamKerja $shiftTerjadwal): ?JamKerja
    {
        if (! $shiftTerjadwal instanceof JamKerja) {
            return null;
        }

        if (! $this->rollingAktif()) {
            return $shiftTerjadwal;
        }

        $kelompok = array_values(array_filter(
            [$pegawai->kelompok, $pegawai->kelompok_kedua],
            fn (mixed $nilai): bool => is_string($nilai) && in_array($nilai, self::KELOMPOK, true),
        ));

        if ($kelompok === []) {
            return $shiftTerjadwal;
        }

        // Shift khusus (mis. JK03 akhir pekan) tidak ikut rolling.
        if (in_array($shiftTerjadwal->kode, $this->kodeJamKerjaDiabaikan(), true)) {
            return $shiftTerjadwal;
        }

        $kantor = $this->shift(self::KODE_SHIFT_KANTOR);
        $wfh = $this->shift(self::KODE_SHIFT_WFH);

        if (! $kantor instanceof JamKerja || ! $wfh instanceof JamKerja) {
            return $shiftTerjadwal;
        }

        return in_array($this->kelompokWfh($tanggal), $kelompok, true) ? $wfh : $kantor;
    }

    public function rollingAktif(): bool
    {
        // Cache per instance: dipanggil ribuan kali dalam satu request rekap.
        return $this->rollingAktifCache ??= Pengaturan::nilai('wfh_aktif', '0') === '1'
            && $this->mingguAcuan() !== null;
    }

    /**
     * Kelompok yang WFH pada minggu tanggal tersebut. Null bila rolling belum
     * dikonfigurasi.
     */
    public function kelompokWfh(CarbonInterface $tanggal): ?string
    {
        $acuan = $this->mingguAcuan();

        if ($acuan === null) {
            return null;
        }

        $tanggalMinggu = CarbonImmutable::instance($tanggal)
            ->setTimezone($this->zonaWaktu())
            ->startOfWeek(CarbonInterface::MONDAY);

        $minggu = (int) floor($acuan->diffInDays($tanggalMinggu, false) / 7);
        $paritas = (($minggu % 2) + 2) % 2;
        $acuanKelompok = $this->kelompokAcuan();

        if ($paritas === 0) {
            return $acuanKelompok;
        }

        return $acuanKelompok === 'A' ? 'B' : 'A';
    }

    public function mingguAcuan(): ?CarbonImmutable
    {
        if ($this->mingguAcuanDibaca) {
            return $this->mingguAcuanCache;
        }

        $this->mingguAcuanDibaca = true;
        $nilai = Pengaturan::nilai('wfh_minggu_acuan');

        if ($nilai === null || trim($nilai) === '') {
            return $this->mingguAcuanCache = null;
        }

        try {
            return $this->mingguAcuanCache = CarbonImmutable::parse($nilai, $this->zonaWaktu())
                ->startOfWeek(CarbonInterface::MONDAY)
                ->startOfDay();
        } catch (Throwable) {
            return $this->mingguAcuanCache = null;
        }
    }

    public function kelompokAcuan(): string
    {
        if ($this->kelompokAcuanCache !== null) {
            return $this->kelompokAcuanCache;
        }

        $nilai = Pengaturan::nilai('wfh_kelompok_acuan', 'A');

        return $this->kelompokAcuanCache = is_string($nilai) && in_array($nilai, self::KELOMPOK, true) ? $nilai : 'A';
    }

    public function shiftTerjadwal(Pegawai $pegawai, CarbonInterface $tanggal): ?JamKerja
    {
        $namaHari = KonfigurasiJamKerja::HARI[$tanggal->dayOfWeekIso - 1];

        return KonfigurasiJamKerja::query()
            ->with('jamKerja')
            ->where('id_pegawai', $pegawai->id)
            ->where('hari', $namaHari)
            ->first()
            ?->jamKerja;
    }

    private function shift(string $kode): ?JamKerja
    {
        if (! array_key_exists($kode, $this->shiftCache)) {
            $this->shiftCache[$kode] = JamKerja::query()->where('kode', $kode)->first();
        }

        return $this->shiftCache[$kode];
    }

    private function zonaWaktu(): string
    {
        return (string) config('presensi.zona_waktu', 'Asia/Jakarta');
    }

    /**
     * @return list<string>
     */
    private function kodeJamKerjaDiabaikan(): array
    {
        $kode = config('presensi.kode_jam_kerja_diabaikan', []);

        return is_array($kode) ? array_values($kode) : [];
    }
}
