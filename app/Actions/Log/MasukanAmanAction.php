<?php

namespace App\Actions\Log;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Membersihkan data masukan permintaan sebelum disimpan ke log.
 *
 * Password, token, dan isi berkas tidak pernah ditulis. Berkas hanya
 * disimpan metadatanya (nama, ukuran, tipe). String panjang (mis. foto base64)
 * dipotong agar satu permintaan tidak membengkakkan tabel log.
 */
class MasukanAmanAction
{
    /**
     * Kunci yang nilainya tidak boleh masuk log sama sekali.
     *
     * @var list<string>
     */
    private const KUNCI_RAHASIA = [
        'password',
        'password_confirmation',
        'current_password',
        '_token',
        'token',
        'secret',
        'remember',
    ];

    /**
     * Kunci berisi berkas/isi biner; hanya metadata berkas yang disimpan.
     *
     * @var list<string>
     */
    private const KUNCI_BERKAS = [
        'foto',
        'foto_masuk',
        'foto_keluar',
        'lampiran',
        'file',
        'berkas',
        'gambar',
        'ttd',
        'tanda_tangan',
    ];

    private const MAKS_KEDALAMAN = 4;

    private const MAKS_ITEM = 50;

    private const MAKS_PANJANG = 500;

    /**
     * @param  array<string, mixed>  $masukan
     * @return array<string, mixed>
     */
    public function __invoke(array $masukan): array
    {
        return $this->bersihkan($masukan, 0);
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    private function bersihkan(array $data, int $kedalaman): array
    {
        if ($kedalaman >= self::MAKS_KEDALAMAN) {
            return ['_diringkas' => 'terlalu dalam'];
        }

        $hasil = [];
        $jumlah = 0;

        foreach ($data as $kunci => $nilai) {
            if ($jumlah >= self::MAKS_ITEM) {
                $hasil['_diringkas'] = 'terlalu banyak';
                break;
            }

            $kunci = (string) $kunci;
            $kunciKecil = strtolower($kunci);

            if ($this->rahasia($kunciKecil)) {
                $hasil[$kunci] = '[disembunyikan]';
            } elseif ($nilai instanceof UploadedFile) {
                $hasil[$kunci] = [
                    'nama' => $nilai->getClientOriginalName(),
                    'ukuran' => $nilai->getSize(),
                    'tipe' => $nilai->getClientMimeType(),
                ];
            } elseif ($this->berkas($kunciKecil)) {
                $hasil[$kunci] = '[berkas]';
            } else {
                $hasil[$kunci] = $this->nilai($nilai, $kedalaman);
            }

            $jumlah++;
        }

        return $hasil;
    }

    private function nilai(mixed $nilai, int $kedalaman): mixed
    {
        if (is_array($nilai)) {
            return $this->bersihkan($nilai, $kedalaman + 1);
        }

        if (is_string($nilai)) {
            if (str_starts_with($nilai, 'data:')) {
                return '[data tertanam]';
            }

            return strlen($nilai) > self::MAKS_PANJANG
                ? Str::limit($nilai, self::MAKS_PANJANG).' [dipotong]'
                : $nilai;
        }

        if (is_bool($nilai) || is_int($nilai) || is_float($nilai) || $nilai === null) {
            return $nilai;
        }

        if (is_object($nilai) && method_exists($nilai, '__toString')) {
            return Str::limit((string) $nilai, self::MAKS_PANJANG);
        }

        return get_debug_type($nilai);
    }

    private function rahasia(string $kunci): bool
    {
        return in_array($kunci, self::KUNCI_RAHASIA, true)
            || str_contains($kunci, 'password')
            || str_contains($kunci, 'token')
            || str_contains($kunci, 'secret');
    }

    private function berkas(string $kunci): bool
    {
        return in_array($kunci, self::KUNCI_BERKAS, true) || str_starts_with($kunci, 'foto');
    }
}
