<?php

namespace App\Services\Etl;

use RuntimeException;

/**
 * Pembaca dump SQL hasil mysqldump dari sistem lama (presensigps).
 *
 * Membaca semua statement `INSERT INTO `tabel` (kolom) VALUES ...`
 * dan mengembalikan barisnya per tabel dalam bentuk array asosiatif.
 * Lihat docs/etl-runbook.md bagian 2 (pemetaan tabel).
 */
class DumpReader
{
    /**
     * Baca file dump dan kelompokkan barisnya per nama tabel.
     *
     * @param  string  $path  lokasi file dump (wajib di luar repo)
     * @return array<string, list<array<string, string|int|null>>>
     *
     * @throws RuntimeException bila file tidak bisa dibaca
     */
    public function read(string $path): array
    {
        $sql = @file_get_contents($path);

        if ($sql === false) {
            throw new RuntimeException("File dump tidak bisa dibaca: {$path}");
        }

        $tables = [];
        $offset = 0;
        $pola = '/INSERT INTO `([^`]+)`\s*\(([^)]*)\)\s*VALUES\s*/i';

        /*
         * Statement dibaca berurutan: satu INSERT diparse sampai selesai sebelum
         * mencari INSERT berikutnya, sehingga teks "INSERT INTO ..." di dalam
         * nilai string tidak pernah dianggap statement palsu.
         */
        while (preg_match($pola, $sql, $cocok, PREG_OFFSET_CAPTURE, $offset) === 1) {
            $tabel = $cocok[1][0];
            $kolom = array_map(
                static fn (string $nama): string => trim($nama, " `\t\n\r"),
                explode(',', $cocok[2][0])
            );
            $mulai = $cocok[0][1] + strlen($cocok[0][0]);
            [$baris, $offset] = $this->parseTuple($sql, $mulai, $kolom);
            $tables[$tabel] = array_merge($tables[$tabel] ?? [], $baris);
        }

        return $tables;
    }

    /**
     * Parse daftar tuple `(v1, v2, ...), (...)` mulai dari $mulai sampai akhir statement.
     *
     * @param  list<string>  $kolom
     * @return array{0: list<array<string, string|int|null>>, 1: int} baris hasil parse dan posisi akhir statement
     */
    private function parseTuple(string $sql, int $mulai, array $kolom): array
    {
        $hasil = [];
        $panjang = strlen($sql);
        $i = $mulai;

        while ($i < $panjang) {
            $karakter = $sql[$i];

            if (ctype_space($karakter) || $karakter === ',') {
                $i++;

                continue;
            }

            if ($karakter !== '(') {
                break; // akhir statement (';') atau konten tak terduga
            }

            $i++; // lewati '('
            $nilai = [];
            $mentah = '';
            $diDalamString = false;
            $escaped = false;
            $tertutup = false;

            while ($i < $panjang) {
                $karakter = $sql[$i];

                if ($diDalamString) {
                    $mentah .= $karakter;
                    if ($escaped) {
                        $escaped = false;
                    } elseif ($karakter === '\\') {
                        $escaped = true;
                    } elseif ($karakter === "'") {
                        $diDalamString = false;
                    }
                    $i++;

                    continue;
                }

                if ($karakter === "'") {
                    $diDalamString = true;
                    $mentah .= $karakter;
                    $i++;

                    continue;
                }

                if ($karakter === ',') {
                    $nilai[] = $mentah;
                    $mentah = '';
                    $i++;

                    continue;
                }

                if ($karakter === ')') {
                    $nilai[] = $mentah;
                    $mentah = '';
                    $i++;
                    $tertutup = true;
                    break;
                }

                $mentah .= $karakter;
                $i++;
            }

            if (! $tertutup || count($nilai) !== count($kolom)) {
                // Jangan diam-diam membuang sisa statement: data hilang tanpa jejak.
                throw new RuntimeException(
                    "Dump tidak valid: tuple rusak atau jumlah kolom tidak cocok pada offset {$i}."
                );
            }

            $baris = [];
            foreach ($kolom as $indeks => $nama) {
                $baris[$nama] = $this->castNilai($nilai[$indeks]);
            }
            $hasil[] = $baris;
        }

        return [$hasil, $i];
    }

    /**
     * Normalisasi satu nilai mentah: NULL → null, string berkuot → string, angka → int.
     */
    private function castNilai(string $mentah): string|int|null
    {
        $mentah = trim($mentah);

        if ($mentah === '' || strcasecmp($mentah, 'NULL') === 0) {
            return null;
        }

        if (strlen($mentah) >= 2 && $mentah[0] === "'" && str_ends_with($mentah, "'")) {
            return $this->unescape(substr($mentah, 1, -1));
        }

        if (preg_match('/^-?\d+$/', $mentah) === 1) {
            // Nol depan adalah bagian identitas (mis. NIP) — jangan diubah jadi int.
            return preg_match('/^-?0\d/', $mentah) === 1 ? $mentah : (int) $mentah;
        }

        return $mentah;
    }

    /**
     * Terjemahkan escape string MySQL sekali jalan.
     *
     * Sengaja bukan str_replace berantai: untuk nilai `C:\\new`, mengganti `\\\\`
     * lebih dulu lalu `\\n` akan menghasilkan newline yang salah.
     */
    private function unescape(string $isi): string
    {
        $hasil = preg_replace_callback(
            '/\\\\(.)/s',
            static fn (array $cocok): string => match ($cocok[1]) {
                '0' => "\0",
                'b' => "\x08",
                'n' => "\n",
                'r' => "\r",
                't' => "\t",
                'Z' => chr(26),
                '\\' => '\\',
                "'" => "'",
                '"' => '"',
                default => $cocok[1],
            },
            $isi
        );

        return $hasil ?? $isi;
    }
}
