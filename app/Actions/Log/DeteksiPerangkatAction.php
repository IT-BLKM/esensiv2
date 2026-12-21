<?php

namespace App\Actions\Log;

/**
 * Menebak jenis perangkat, sistem operasi, dan peramban dari User-Agent.
 *
 * Sengaja tanpa dependensi pihak ketiga: aplikasi hanya butuh label ringkas
 * untuk ditampilkan di halaman Log, bukan deteksi perangkat tingkat lanjut.
 */
class DeteksiPerangkatAction
{
    public const DESKTOP = 'Desktop';

    public const PONSEL = 'Ponsel';

    public const TABLET = 'Tablet';

    public const BOT = 'Bot';

    public const TIDAK_DIKETAHUI = 'Tidak diketahui';

    /**
     * @var list<string>
     */
    public const DAFTAR_PERANGKAT = [
        self::DESKTOP,
        self::PONSEL,
        self::TABLET,
        self::BOT,
        self::TIDAK_DIKETAHUI,
    ];

    /**
     * @return array{perangkat: string, sistem_operasi: string, peramban: string}
     */
    public function __invoke(?string $userAgent): array
    {
        $ua = strtolower(trim((string) $userAgent));

        if ($ua === '') {
            return [
                'perangkat' => self::TIDAK_DIKETAHUI,
                'sistem_operasi' => self::TIDAK_DIKETAHUI,
                'peramban' => self::TIDAK_DIKETAHUI,
            ];
        }

        return [
            'perangkat' => $this->perangkat($ua),
            'sistem_operasi' => $this->sistemOperasi($ua),
            'peramban' => $this->peramban($ua),
        ];
    }

    private function perangkat(string $ua): string
    {
        if (preg_match('/bot|crawl|spider|slurp|curl|wget|python-requests|headless/i', $ua) === 1) {
            return self::BOT;
        }

        if (
            str_contains($ua, 'ipad') || str_contains($ua, 'tablet')
            || str_contains($ua, 'silk')
            || (str_contains($ua, 'android') && ! str_contains($ua, 'mobile'))
        ) {
            return self::TABLET;
        }

        if (
            str_contains($ua, 'mobile') || str_contains($ua, 'iphone')
            || str_contains($ua, 'ipod') || str_contains($ua, 'windows phone')
        ) {
            return self::PONSEL;
        }

        return self::DESKTOP;
    }

    private function sistemOperasi(string $ua): string
    {
        return match (true) {
            str_contains($ua, 'windows phone') => 'Windows Phone',
            str_contains($ua, 'android') => 'Android',
            str_contains($ua, 'iphone'), str_contains($ua, 'ipad'), str_contains($ua, 'ipod') => 'iOS',
            str_contains($ua, 'windows') => 'Windows',
            str_contains($ua, 'cros') => 'ChromeOS',
            str_contains($ua, 'ubuntu') => 'Ubuntu',
            str_contains($ua, 'mac os x'), str_contains($ua, 'macintosh') => 'macOS',
            str_contains($ua, 'linux') => 'Linux',
            default => 'Lainnya',
        };
    }

    private function peramban(string $ua): string
    {
        return match (true) {
            str_contains($ua, 'edg/'), str_contains($ua, 'edge/'),
            str_contains($ua, 'edgios'), str_contains($ua, 'edga') => 'Microsoft Edge',
            str_contains($ua, 'opr/'), str_contains($ua, 'opera') => 'Opera',
            str_contains($ua, 'samsungbrowser') => 'Samsung Internet',
            str_contains($ua, 'firefox/'), str_contains($ua, 'fxios') => 'Firefox',
            str_contains($ua, 'chrome/'), str_contains($ua, 'crios') => 'Chrome',
            str_contains($ua, 'safari/') => 'Safari',
            default => 'Lainnya',
        };
    }
}
