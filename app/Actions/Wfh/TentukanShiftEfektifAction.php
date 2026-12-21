<?php

namespace App\Actions\Wfh;

use App\Models\JamKerja;
use App\Models\KonfigurasiJamKerja;
use App\Models\Pegawai;
use App\Models\PegawaiWfhKelompok;
use App\Models\Pengaturan;
use App\Models\WfhHari;
use App\Models\WfhJadwal;
use App\Models\WfhKonfigurasiHistori;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Tentukan shift efektif pegawai pada satu tanggal (#169).
 *
 * Rolling WFH hanya berlaku bila admin mengaktifkannya dan tanggal acuan
 * sudah diisi. Kelompok WFH bergiliran mingguan sesuai urutan daftar grup;
 * kelompok yang sedang WFH memakai JWFH pada hari yang masuk pola harinya
 * (bila pola kosong: semua hari kerja), kelompok lain memakai JK02 pada hari
 * pola itu. Hari di luar pola memakai jadwal normal pegawai.
 *
 * `wfh_grup` adalah daftar giliran rolling. Kelompok acara/khusus
 * (`wfh_grup_acara`, mis. 23DES) boleh dipakai keanggotaan dan jadwal per
 * tanggal tanpa ikut berputar, sehingga kegiatan satu hari tidak menggeser
 * giliran A/B.
 *
 * Jadwal WFH per tanggal (`wfh_jadwal`) didahulukan dari rolling: bila tanggal
 * itu punya baris, kelompok yang tercantum memakai JWFH dan pegawai lain tetap
 * memakai shift terjadwalnya, tanpa menunggu rolling aktif. Ini untuk kegiatan
 * satu hari seperti WFH 23 Desember atau 4 Januari yang tidak mengikuti pola
 * mingguan.
 *
 * Shift yang sengaja diabaikan (mis. JK03 untuk akhir pekan) tidak pernah
 * ditimpa. Shift pengganti juga hanya dipakai bila jamnya kompatibel dengan
 * shift terjadwal (bukan lintas hari, tidak membuka absen lebih lambat, tidak
 * memotong jam pulang) - lihat ADR-0023. Semua pemakai jadwal harus lewat
 * action ini agar jam yang dipakai konsisten.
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

    /** @var array<string, JamKerja|null> */
    private array $shiftTerjadwalCache = [];

    /** @var array<string, array{aktif: bool, minggu_acuan: CarbonImmutable|null, kelompok_acuan: string|null, grup: list<string>, pola: array<string, list<string>>}|null> */
    private array $konfigurasiCache = [];

    /** @var Collection<int, WfhKonfigurasiHistori>|null */
    private ?Collection $konfigurasiSemua = null;

    /** @var array<string, list<string>|null> */
    private array $jadwalKhususCache = [];

    /** @var array<string, list<string>>|null */
    private ?array $jadwalKhususSemua = null;

    /** @var array<int, list<array{kelompok: string, mulai: string, sampai: string|null}>> */
    private array $keanggotaanCache = [];

    /** @var list<string>|null */
    private ?array $grupSekarangCache = null;

    /** @var list<string>|null */
    private ?array $grupAcaraCache = null;

    /** @var list<string>|null */
    private ?array $semuaGrupCache = null;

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

        // Semua keputusan jadwal memakai tanggal kantor (Asia/Jakarta), bukan
        // tanggal UTC pemanggil; timestamp dekat tengah malam bisa beda hari.
        $tanggal = $this->tanggalKantor($tanggal);

        // Shift khusus (mis. JK03 akhir pekan) tidak ikut WFH.
        if (in_array($shiftTerjadwal->kode, $this->kodeJamKerjaDiabaikan(), true)) {
            return $shiftTerjadwal;
        }

        $putusan = $this->putusan($pegawai, $tanggal);

        if ($putusan === null) {
            return $shiftTerjadwal;
        }

        $pengganti = $putusan['wfh']
            ? $this->shift(self::KODE_SHIFT_WFH)
            : ($putusan['ganti_kantor'] ? $this->shift(self::KODE_SHIFT_KANTOR) : null);

        /*
         * Shift pengganti hanya dipakai bila jamnya kompatibel. Tanpa ini,
         * pegawai shift malam/pagi bisa kehilangan jam absennya sendiri
         * (mis. tidak bisa absen pulang setelah tengah malam).
         */
        if (! $pengganti instanceof JamKerja || ! $this->kompatibel($shiftTerjadwal, $pengganti)) {
            return $shiftTerjadwal;
        }

        return $putusan['wfh']
            ? $this->selaraskanJamPulang($pengganti, $shiftTerjadwal)
            : $pengganti;
    }

    /**
     * Apakah pegawai dijadwalkan WFH pada tanggal itu.
     *
     * Dipakai validasi radius presensi: keputusan WFH tidak boleh bergantung
     * pada ada/tidaknya baris shift JWFH atau kompatibilitas jam shift.
     */
    public function wfhPada(Pegawai $pegawai, CarbonInterface $tanggal): bool
    {
        $putusan = $this->putusan($pegawai, $this->tanggalKantor($tanggal));

        return ($putusan['wfh'] ?? false) === true;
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
        $tanggal = $this->tanggalKantor($tanggal);
        $konfigurasi = $this->konfigurasiPada($tanggal);

        if ($konfigurasi === null || $konfigurasi['minggu_acuan'] === null || $konfigurasi['grup'] === []) {
            return null;
        }

        $grup = $konfigurasi['grup'];
        $indexAcuan = array_search($konfigurasi['kelompok_acuan'], $grup, true);
        $indexAcuan = $indexAcuan === false ? 0 : $indexAcuan;

        $tanggalMinggu = $tanggal->startOfWeek(CarbonInterface::MONDAY);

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
     * Kelompok acara/khusus yang dipakai jadwal per tanggal dan penugasan
     * pegawai, tetapi TIDAK ikut giliran rolling mingguan.
     *
     * @return list<string>
     */
    public function daftarGrupAcara(): array
    {
        return $this->grupAcaraCache ??= self::parseGrup(Pengaturan::nilai('wfh_grup_acara', ''));
    }

    /**
     * Semua kelompok yang boleh dipakai keanggotaan dan jadwal per tanggal:
     * kelompok rolling ditambah kelompok acara.
     *
     * @return list<string>
     */
    public function semuaGrup(): array
    {
        return $this->semuaGrupCache ??= array_values(array_unique([
            ...$this->daftarGrup(),
            ...$this->daftarGrupAcara(),
        ]));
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
        $namaHari = KonfigurasiJamKerja::HARI[$this->tanggalKantor($tanggal)->dayOfWeekIso - 1];
        $kunci = $pegawai->id.'|'.$namaHari;

        if (! array_key_exists($kunci, $this->shiftTerjadwalCache)) {
            $this->shiftTerjadwalCache[$kunci] = KonfigurasiJamKerja::query()
                ->with('jamKerja')
                ->where('id_pegawai', $pegawai->id)
                ->where('hari', $namaHari)
                ->first()
                ?->jamKerja;
        }

        return $this->shiftTerjadwalCache[$kunci];
    }

    /**
     * Konfigurasi WFH yang berlaku pada tanggal tersebut.
     *
     * @return array{aktif: bool, minggu_acuan: CarbonImmutable|null, kelompok_acuan: string|null, grup: list<string>, pola: array<string, list<string>>}|null
     */
    private function konfigurasiPada(CarbonInterface $tanggal): ?array
    {
        $key = $this->tanggalKantor($tanggal)->format('Y-m-d');

        if (array_key_exists($key, $this->konfigurasiCache)) {
            return $this->konfigurasiCache[$key];
        }

        $baris = ($this->konfigurasiSemua ??= WfhKonfigurasiHistori::query()
            ->orderByDesc('berlaku_mulai')
            ->orderByDesc('id')
            ->get())
            ->first(fn (WfhKonfigurasiHistori $item): bool => (string) $item->getRawOriginal('berlaku_mulai') <= $key);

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

    /**
     * Keputusan WFH pada satu tanggal, tanpa melihat shift terjadwal.
     *
     * `wfh` = pegawai benar-benar WFH; `ganti_kantor` = hari pola rolling
     * tetapi pegawai sedang bukan kelompok giliran, sehingga shift kantor
     * dipakai bila jamnya kompatibel. Null = tidak ada aturan yang berlaku.
     *
     * @return array{wfh: bool, ganti_kantor: bool}|null
     */
    private function putusan(Pegawai $pegawai, CarbonInterface $tanggal): ?array
    {
        // Jadwal per tanggal didahulukan, bahkan saat rolling tidak aktif.
        $jadwalKhusus = $this->jadwalKhusus($tanggal);

        if ($jadwalKhusus !== null) {
            $kelompokPegawai = $this->kelompokPegawai($pegawai, $tanggal);

            return [
                'wfh' => $kelompokPegawai !== []
                    && array_intersect($jadwalKhusus, $kelompokPegawai) !== [],
                'ganti_kantor' => false,
            ];
        }

        $konfigurasi = $this->konfigurasiPada($tanggal);

        if ($konfigurasi === null || ! $konfigurasi['aktif'] || $konfigurasi['minggu_acuan'] === null) {
            return null;
        }

        $kelompokPegawai = $this->kelompokPegawai($pegawai, $tanggal);

        if ($kelompokPegawai === []) {
            return null;
        }

        $grupWfh = $this->kelompokWfh($tanggal);

        if ($grupWfh === null) {
            return null;
        }

        $pola = $konfigurasi['pola'][$grupWfh] ?? [];

        if ($pola !== [] && ! in_array($this->namaHari($tanggal), $pola, true)) {
            // Hari di luar pola WFH: jadwal normal pegawai tetap berlaku
            // (mis. Senin JK01), bukan dipaksa shift kantor.
            return null;
        }

        $wfh = in_array($grupWfh, $kelompokPegawai, true);

        return ['wfh' => $wfh, 'ganti_kantor' => ! $wfh];
    }

    /**
     * Shift pengganti tidak boleh merusak jam absen pegawai:
     * - shift terjadwal lintas tengah malam tidak pernah diganti (absen
     *   pulangnya bergantung pada shift asli),
     * - jam buka absen masuk tidak boleh lebih lambat,
     * - jam pulang tidak boleh lebih awal.
     */
    private function kompatibel(JamKerja $terjadwal, JamKerja $pengganti): bool
    {
        if ($terjadwal->jam_pulang <= $terjadwal->jam_masuk) {
            return false;
        }

        return $pengganti->awal_masuk <= $terjadwal->awal_masuk
            && $pengganti->jam_pulang >= $terjadwal->jam_pulang;
    }

    /**
     * Shift WFH tetap memakai identitas JWFH, tetapi jam pulangnya mengikuti
     * shift yang terjadwal hari itu (16:00 Senin-Kamis, 16:30 Jumat). Master
     * JWFH hanya punya satu jam pulang, sehingga tanpa penyesuaian ini pegawai
     * WFH di hari kerja biasa dinilai pulang cepat atau terkunci menunggu 16:30.
     */
    private function selaraskanJamPulang(JamKerja $wfh, JamKerja $terjadwal): JamKerja
    {
        $jamPulang = $terjadwal->jam_pulang;

        if (! is_string($jamPulang) || $wfh->jam_pulang === $jamPulang) {
            return $wfh;
        }

        $selaras = clone $wfh;
        $selaras->jam_pulang = $jamPulang;

        return $selaras;
    }

    /**
     * @return list<string>|null Null bila tidak ada jadwal khusus pada tanggal itu.
     */
    private function jadwalKhusus(CarbonInterface $tanggal): ?array
    {
        $kunci = $tanggal->format('Y-m-d');

        if (! array_key_exists($kunci, $this->jadwalKhususCache)) {
            /*
             * Semua jadwal per tanggal dimuat sekali: rekap tahunan memanggil
             * ini untuk ratusan tanggal dan isinya sangat sedikit.
             */
            $this->jadwalKhususSemua ??= WfhJadwal::query()
                ->orderBy('kelompok')
                ->get(['tanggal', 'kelompok'])
                ->groupBy(fn (WfhJadwal $item): string => substr((string) $item->tanggal, 0, 10))
                ->map(fn ($items): array => $items->pluck('kelompok')
                    ->map(fn (mixed $kode): string => (string) $kode)
                    ->values()
                    ->all())
                ->all();

            $this->jadwalKhususCache[$kunci] = $this->jadwalKhususSemua[$kunci] ?? null;
        }

        return $this->jadwalKhususCache[$kunci];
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
     * Tanggal yang sudah dinormalisasi ke zona waktu kantor.
     */
    private function tanggalKantor(CarbonInterface $tanggal): CarbonImmutable
    {
        return CarbonImmutable::instance($tanggal)->setTimezone($this->zonaWaktu());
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
