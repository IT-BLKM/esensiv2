<?php

namespace App\Actions\Log;

use Illuminate\Support\Str;

/**
 * Meringkas satu permintaan HTTP menjadi modul, aksi, dan deskripsi yang
 * mudah dibaca di halaman Log.
 *
 * Modul diambil dari nama route (awalan admin/pegawai dibuang), aksi dari
 * segmen terakhir route + metode HTTP. Route yang tidak dikenal tetap dicatat
 * memakai segmen pertama jalur agar percobaan membuka URL liar tetap terlihat.
 */
class RingkasAktivitasAction
{
    /**
     * Label modul yang dikenal. Kunci = awalan nama route setelah
     * `admin.`/`pegawai.` dibuang.
     *
     * @var array<string, string>
     */
    private const LABEL_MODUL = [
        'login' => 'Autentikasi',
        'logout' => 'Autentikasi',
        'dashboard' => 'Dashboard',
        'pegawai' => 'Pegawai',
        'presensi' => 'Presensi',
        'histori' => 'Histori Presensi',
        'pengajuan' => 'Pengajuan',
        'tukin' => 'TUKIN',
        'password' => 'Akun',
        'profil' => 'Profil',
        'departemen' => 'Departemen',
        'jam-kerja' => 'Jam Kerja',
        'cuti' => 'Cuti',
        'saldo-cuti' => 'Saldo Cuti',
        'hari-libur' => 'Hari Libur',
        'monitoring' => 'Monitoring',
        'laporan' => 'Laporan',
        'rekap' => 'Rekap Keterlambatan',
        'tukin-nominal' => 'Nominal TUKIN',
        'tunjangan' => 'Aturan TUKIN',
        'konfigurasi' => 'Konfigurasi',
        'presensi-koreksi' => 'Koreksi Presensi',
        'log' => 'Log Aktivitas',
        'dev' => 'Halaman Pengembang',
    ];

    /**
     * @return array{modul: string, aksi: string, deskripsi: string}
     */
    public function __invoke(?string $rute, string $metode, string $jalur, bool $terautentikasi): array
    {
        $kodeModul = $this->kodeModul($rute, $jalur);
        $modul = self::LABEL_MODUL[$kodeModul] ?? Str::headline($kodeModul);
        $aksi = $this->aksi($rute, $metode, $terautentikasi);

        return [
            'modul' => $modul,
            'aksi' => $aksi,
            'deskripsi' => $this->deskripsi($aksi, $modul),
        ];
    }

    private function kodeModul(?string $rute, string $jalur): string
    {
        if ($rute !== null && $rute !== '') {
            $bagian = explode('.', $rute);

            while ($bagian !== [] && in_array($bagian[0], ['admin', 'pegawai'], true)) {
                array_shift($bagian);
            }

            if ($bagian !== []) {
                return $bagian[0] === 'logout' ? 'login' : $bagian[0];
            }
        }

        $bagianJalur = array_values(array_filter(explode('/', trim($jalur, '/'))));

        if ($bagianJalur === []) {
            return 'umum';
        }

        if (in_array($bagianJalur[0], ['admin', 'pegawai'], true) && isset($bagianJalur[1])) {
            return $bagianJalur[1];
        }

        return $bagianJalur[0];
    }

    private function aksi(?string $rute, string $metode, bool $terautentikasi): string
    {
        $r = strtolower((string) $rute);

        return match (true) {
            $r === 'login.store' => $terautentikasi ? 'login' : 'login_gagal',
            $r === 'logout' => 'logout',
            str_ends_with($r, '.unlock.store') => 'buka_koreksi',
            str_ends_with($r, '.unlock') => 'buka_koreksi',
            str_ends_with($r, '.lock') => 'kunci_koreksi',
            str_ends_with($r, '.approve') => 'setujui',
            str_ends_with($r, '.reject') => 'tolak',
            str_ends_with($r, '.cancel') => 'batalkan',
            str_ends_with($r, '.tangguhkan') => 'tangguhkan',
            str_ends_with($r, '.bataltangguhan') => 'batal_tangguhkan',
            str_ends_with($r, '.kunci') => 'kunci',
            str_ends_with($r, '.buka') => 'buka',
            str_contains($r, '.export') || str_ends_with($r, '.excel')
                || str_ends_with($r, '.pdf') || str_ends_with($r, '.slip') => 'ekspor',
            $r === 'presensi.store' => 'absen',
            $r === 'password.update' => 'ubah_password',
            str_ends_with($r, '.store') => 'tambah',
            str_ends_with($r, '.update') => 'ubah',
            str_ends_with($r, '.destroy') => 'hapus',
            $metode === 'GET' || $metode === 'HEAD' => match (true) {
                str_ends_with($r, '.create'), str_ends_with($r, '.edit') => 'form',
                str_ends_with($r, '.show') => 'detail',
                default => 'lihat',
            },
            $metode === 'DELETE' => 'hapus',
            $metode === 'PUT' || $metode === 'PATCH' => 'ubah',
            $metode === 'POST' => 'aksi',
            default => 'lainnya',
        };
    }

    private function deskripsi(string $aksi, string $modul): string
    {
        return match ($aksi) {
            'login' => 'Masuk ke aplikasi',
            'login_gagal' => 'Percobaan masuk gagal',
            'logout' => 'Keluar dari aplikasi',
            'lihat' => "Membuka halaman {$modul}",
            'detail' => "Membuka detail {$modul}",
            'form' => "Membuka formulir {$modul}",
            'tambah' => "Menambah data {$modul}",
            'ubah' => "Mengubah data {$modul}",
            'hapus' => "Menghapus data {$modul}",
            'setujui' => "Menyetujui {$modul}",
            'tolak' => "Menolak {$modul}",
            'batalkan' => "Membatalkan {$modul}",
            'tangguhkan' => "Menangguhkan {$modul}",
            'batal_tangguhkan' => "Membatalkan penangguhan {$modul}",
            'kunci' => "Mengunci {$modul}",
            'buka' => "Membuka {$modul}",
            'buka_koreksi' => 'Membuka area koreksi presensi',
            'kunci_koreksi' => 'Mengunci area koreksi presensi',
            'ekspor' => "Mengekspor {$modul}",
            'absen' => 'Melakukan absensi',
            'ubah_password' => 'Mengubah password akun',
            default => "Aktivitas {$modul}",
        };
    }
}
