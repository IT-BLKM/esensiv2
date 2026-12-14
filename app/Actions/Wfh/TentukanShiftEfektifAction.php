<?php

namespace App\Actions\Wfh;

use App\Models\JamKerja;
use App\Models\KonfigurasiJamKerja;
use App\Models\Pegawai;
use App\Models\PegawaiWfhKelompok;
use App\Models\Pengaturan;
use App\Models\WfhHari;
use App\Models\WfhKonfigurasiHistori;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Throwable;

/**
 * Tentukan shift efektif pegawai pada satu tanggal (#169).
 *
 * Rolling WFH hanya berlaku bila admin mengaktifkannya dan tanggal acuan
 * sudah diisi. Kelompok WFH bergiliran mingguan sesuai urutan daftar grup;
 * kelompok yang sedang WFH memakai JWFH pada hari yang masuk pola harinya
 * (bila pola kosong: semua hari kerja), kelompok lain memakai JK02 pada hari
 * pola itu. Hari di luar pola memakai jadwal normal pegawai.
 * Shift yang sengaja diabaikan (mis. JK03 untuk akhir pekan) tidak pernah
 * ditimpa. Semua pemakai jadwal harus lewat action ini agar jam yang dipakai
 * konsisten.
 *
 * Konfigurasi dan keanggotaan dibaca dari riwayat berlaku pada tanggal
 * tersebut, sehingga perubahan hari ini tidak mengubah laporan lampau.
 */
class TentukanShiftEfektifAction
{
    public const KODE_SHIFT_KANTOR = 'JK02';

    public const KODE_SHIFT_WFH = 'JWFH';

    public const GRUP_DEFAULT = 'A,B';

    /** @var array<string, JamKerja|null> */
    private array $shiftCache = [];

    /** @var array<string, array{aktif: bool, minggu_acuan: CarbonImmutable|null, kelompok_acuan: string|null, grup: list<string>, pola: array<string, list<string>>}|null> */
    private array $konfigurasiCache = [];

    /** @var array<int, list<array{kelompok: string, mulai: string, sampai: string|null}>> */
    private array $keanggotaanCache = [];

    /** @var list<string>|null */
    private ?array $grupSekarangCache = null;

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

        $konfigurasi = $this->konfigurasiPada($tanggal);

        if ($konfigurasi === null || ! $konfigurasi['aktif'] || $konfigurasi['minggu_acuan'] === null) {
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

        $kelompokPegawai = $this->kelompokPegawai($pegawai, $tanggal);

        if ($kelompokPegawai === []) {
            return $shiftTerjadwal;
        }

        $grupWfh = $this->kelompokWfh($tanggal);

        if ($grupWfh === null) {
            return $shiftTerjadwal;
        }

        $pola = $konfigurasi['pola'][$grupWfh] ?? [];

        if ($pola !== [] && ! in_array($this->namaHari($tanggal), $pola, true)) {
            // Hari di luar pola WFH: jadwal normal pegawai tetap berlaku
            // (mis. Senin JK01), bukan dipaksa shift kantor.
            return $shiftTerjadwal;
        }

        return in_array($grupWfh, $kelompokPegawai, true) ? $wfh : $kantor;
    }

    public function rollingAktif(): bool
    {
        $konfigurasi = $this->konfigurasiPada(CarbonImmutable::now($this->zonaWaktu()));

        return $konfigurasi !== null
            && $konfigurasi['aktif']
            && $konfigurasi['minggu_acuan'] !== null;
    }

    /**
     * Kelompok yang WFH pada minggu tanggal tersebut. Null bila rolling belum
     * dikonfigurasi.
     */
    public function kelompokWfh(CarbonInterface $tanggal): ?string
    {
        $konfigurasi = $this->konfigurasiPada($tanggal);

        if ($konfigurasi === null || $konfigurasi['minggu_acuan'] === null || $konfigurasi['grup'] === []) {
            return null;
        }

        $grup = $konfigurasi['grup'];
        $indexAcuan = array_search($konfigurasi['kelompok_acuan'], $grup, true);
        $indexAcuan = $indexAcuan === false ? 0 : $indexAcuan;

        $tanggalMinggu = CarbonImmutable::instance($tanggal)
            ->setTimezone($this->zonaWaktu())
            ->startOfWeek(CarbonInterface::MONDAY);

        $minggu = (int) floor($konfigurasi['minggu_acuan']->diffInDays($tanggalMinggu, false) / 7);
        $jumlah = count($grup);
        $index = (($indexAcuan + $minggu) % $jumlah + $jumlah) % $jumlah;

        return $grup[$index];
    }

    public function mingguAcuan(): ?CarbonImmutable
    {
        $nilai = Pengaturan::nilai('wfh_minggu_acuan');

        if ($nilai === null || trim($nilai) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($nilai, $this->zonaWaktu())
                ->startOfWeek(CarbonInterface::MONDAY)
                ->startOfDay();
        } catch (Throwable) {
            return null;
        }
    }

    public function kelompokAcuan(): string
    {
        $grup = $this->daftarGrup();
        $nilai = Pengaturan::nilai('wfh_kelompok_acuan', $grup[0] ?? 'A');

        return is_string($nilai) && in_array($nilai, $grup, true) ? $nilai : ($grup[0] ?? 'A');
    }

    /**
     * Daftar kelompok WFH yang sedang dikonfigurasi (urutan = urutan giliran).
     *
     * @return list<string>
     */
    public function daftarGrup(): array
    {
        return $this->grupSekarangCache ??= (function (): array {
            $grup = self::parseGrup(Pengaturan::nilai('wfh_grup', self::GRUP_DEFAULT));

            return $grup === [] ? ['A', 'B'] : $grup;
        })();
    }

    /**
     * Pola hari yang tersimpan sekarang (untuk form admin).
     *
     * @return array<string, list<string>>
     */
    public function polaSaatIni(): array
    {
        return WfhHari::query()
            ->get()
            ->groupBy('kelompok')
            ->map(fn ($items): array => $items->pluck('hari')->values()->all())
            ->all();
    }

    /**
     * Parse daftar kode kelompok "A,B,C" menjadi list unik berhuruf besar.
     *
     * @return list<string>
     */
    public static function parseGrup(?string $nilai): array
    {
        $hasil = [];

        foreach (explode(',', (string) $nilai) as $kode) {
            $kode = strtoupper(trim($kode));

            if ($kode !== '' && preg_match('/^[A-Z0-9]{1,10}$/', $kode) === 1 && ! in_array($kode, $hasil, true)) {
                $hasil[] = $kode;
            }
        }

        return $hasil;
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

    /**
     * Konfigurasi WFH yang berlaku pada tanggal tersebut.
     *
     * @return array{aktif: bool, minggu_acuan: CarbonImmutable|null, kelompok_acuan: string|null, grup: list<string>, pola: array<string, list<string>>}|null
     */
    private function konfigurasiPada(CarbonInterface $tanggal): ?array
    {
        $key = $tanggal->format('Y-m-d');

        if (array_key_exists($key, $this->konfigurasiCache)) {
            return $this->konfigurasiCache[$key];
        }

        $baris = WfhKonfigurasiHistori::query()
            ->where('berlaku_mulai', '<=', $key)
            ->orderByDesc('berlaku_mulai')
            ->orderByDesc('id')
            ->first();

        if ($baris === null) {
            return $this->konfigurasiCache[$key] = null;
        }

        $grup = self::parseGrup((string) $baris->grup);
        $pola = [];
        $polaMentah = $baris->getAttribute('pola');

        if (is_array($polaMentah)) {
            foreach ($polaMentah as $kode => $hari) {
                if (is_string($kode) && is_array($hari)) {
                    $pola[$kode] = array_values(array_filter($hari, fn (mixed $item): bool => is_string($item)));
                }
            }
        }

        $mingguAcuan = $baris->getRawOriginal('minggu_acuan');
        $kelompokAcuan = $baris->getAttribute('kelompok_acuan');

        return $this->konfigurasiCache[$key] = [
            'aktif' => (bool) $baris->aktif,
            'minggu_acuan' => $mingguAcuan === null || $mingguAcuan === ''
                ? null
                : CarbonImmutable::parse((string) $mingguAcuan, $this->zonaWaktu())
                    ->startOfWeek(CarbonInterface::MONDAY)
                    ->startOfDay(),
            'kelompok_acuan' => $kelompokAcuan === null ? null : (string) $kelompokAcuan,
            'grup' => $grup === [] ? ['A', 'B'] : $grup,
            'pola' => $pola,
        ];
    }

    /**
     * Kelompok yang berlaku untuk pegawai pada tanggal tersebut.
     *
     * @return list<string>
     */
    private function kelompokPegawai(Pegawai $pegawai, CarbonInterface $tanggal): array
    {
        $semua = $this->keanggotaanCache[$pegawai->id] ??= $pegawai->kelompokWfh()
            ->orderBy('mulai')
            ->get(['kelompok', 'mulai', 'sampai'])
            ->map(function (PegawaiWfhKelompok $baris): array {
                $mulai = (string) $baris->getRawOriginal('mulai');
                $sampai = $baris->getRawOriginal('sampai');

                return [
                    'kelompok' => (string) $baris->getAttribute('kelompok'),
                    'mulai' => $mulai,
                    'sampai' => $sampai === null ? null : (string) $sampai,
                ];
            })
            ->all();

        $tanggalTeks = $tanggal->format('Y-m-d');
        $hasil = [];

        foreach ($semua as $baris) {
            if ($baris['mulai'] <= $tanggalTeks && ($baris['sampai'] === null || $baris['sampai'] >= $tanggalTeks)) {
                $hasil[$baris['kelompok']] = true;
            }
        }

        return array_keys($hasil);
    }

    private function namaHari(CarbonInterface $tanggal): string
    {
        return KonfigurasiJamKerja::HARI[$tanggal->dayOfWeekIso - 1];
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
