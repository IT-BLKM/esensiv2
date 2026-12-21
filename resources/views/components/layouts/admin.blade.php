@props([
    'title' => null,
])

@php
    $pengguna = auth()->user();

    /*
     * Satu-satunya daftar menu admin (issue #23).
     * Menambah menu = menambah baris di sini + route dengan nama yang sama.
     * `pola` dipakai menandai menu aktif, termasuk route turunan
     * (admin.pegawai.create, dst.) yang menyusul di issue fitur masing-masing.
     */
    $menu = [
        ['label' => 'Dashboard', 'icon' => 'dashboard', 'route' => 'admin.dashboard', 'pola' => 'admin.dashboard'],
        ['label' => 'Pegawai', 'icon' => 'pegawai', 'route' => 'admin.pegawai.index', 'pola' => 'admin.pegawai.*'],
        ['label' => 'Departemen', 'icon' => 'departemen', 'route' => 'admin.departemen.index', 'pola' => 'admin.departemen.*'],
        ['label' => 'Jam Kerja', 'icon' => 'jam', 'route' => 'admin.jam-kerja.index', 'pola' => 'admin.jam-kerja.*'],
        ['label' => 'Cuti', 'icon' => 'cuti', 'route' => 'admin.cuti.index', 'pola' => 'admin.cuti.*'],
        ['label' => 'Saldo Cuti', 'icon' => 'cuti', 'route' => 'admin.saldo-cuti.index', 'pola' => 'admin.saldo-cuti.*'],
        ['label' => 'Hari Libur', 'icon' => 'cuti', 'route' => 'admin.hari-libur.index', 'pola' => 'admin.hari-libur.*'],
        ['label' => 'Monitoring', 'icon' => 'monitoring', 'route' => 'admin.monitoring.index', 'pola' => 'admin.monitoring.*'],
        ['label' => 'Pengajuan', 'icon' => 'pengajuan', 'route' => 'admin.pengajuan.index', 'pola' => 'admin.pengajuan.*'],
        ['label' => 'Laporan', 'icon' => 'laporan', 'route' => 'admin.laporan.index', 'pola' => 'admin.laporan.*'],
        ['label' => 'Rekap', 'icon' => 'laporan', 'route' => 'admin.rekap.index', 'pola' => 'admin.rekap.*'],
        ['label' => 'TUKIN', 'icon' => 'tukin', 'route' => 'admin.tukin.index', 'pola' => 'admin.tukin.*'],
        ['label' => 'Nominal TUKIN', 'icon' => 'tukin', 'route' => 'admin.tukin-nominal.index', 'pola' => 'admin.tukin-nominal.*'],
        ['label' => 'Aturan TUKIN', 'icon' => 'konfigurasi', 'route' => 'admin.tunjangan.index', 'pola' => 'admin.tunjangan.*'],
        ['label' => 'Konfigurasi', 'icon' => 'konfigurasi', 'route' => 'admin.konfigurasi.index', 'pola' => 'admin.konfigurasi.*'],
        ['label' => 'Log', 'icon' => 'histori', 'route' => 'admin.log.index', 'pola' => 'admin.log.*'],
    ];

    /*
     * Hak menu ketua (#177): hanya dashboard dan panel pengajuan. Filter
     * memakai awalan nama route supaya menu master data baru otomatis
     * tidak tampil untuk ketua, lalu tautan ke halaman pegawai ditambahkan
     * karena ketua tetap pegawai (presensi, histori, TUKIN, pengajuan).
     */
    if ($pengguna?->role === 'ketua') {
        $menu = array_values(array_filter(
            $menu,
            fn (array $item): bool => str_starts_with($item['route'], 'admin.dashboard')
                || str_starts_with($item['route'], 'admin.pengajuan'),
        ));

        $menu[] = [
            'label' => 'Halaman Pegawai',
            'icon' => 'presensi',
            'route' => 'dashboard',
            'pola' => 'dashboard',
        ];
    }
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ? $title.' — '.config('app.name') : config('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="48x48">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon-16x16.png') }}">
    <x-pwa-head />
    @vite(['resources/css/app.css', 'resources/js/pwa.js'])
</head>
<body class="flex min-h-screen flex-col bg-gray-50 text-gray-900 md:h-dvh md:min-h-0 md:overflow-hidden print:block print:h-auto print:overflow-visible">
    <header class="sticky top-0 z-30 shrink-0 border-b border-gray-200 bg-white print:static">
        <div class="flex h-16 items-center gap-3 px-4 md:px-6">
            <button
                id="toggle-sidebar"
                type="button"
                aria-controls="sidebar"
                aria-expanded="false"
                aria-label="Buka menu navigasi"
                class="inline-flex items-center justify-center rounded-md p-2 text-gray-700 hover:bg-gray-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-700 md:hidden"
            >
                <x-icon name="menu" />
            </button>

            {{--
                Teks "Esensi" dihapus dari header atas permintaan QA (25 Nov 2026).
                Karena gambar logo bersifat dekoratif (alt=""), tautan jadi tanpa
                nama aksesibel — aria-label ini yang menggantikannya.
            --}}
            <a
                href="{{ route('admin.dashboard') }}"
                aria-label="Beranda admin"
                class="flex items-center gap-2 rounded-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-700"
            >
                <img src="{{ asset('images/logo-esensi.jpg') }}" alt="" class="h-8 w-auto object-contain">
            </a>

            <div class="ml-auto flex items-center gap-3">
                <div class="hidden text-right sm:block">
                    <p class="text-sm font-medium text-gray-900">{{ $pengguna?->nama }}</p>
                    <p class="text-xs text-gray-600">
                        {{ match ($pengguna?->role) {
                            'admin' => 'Administrator',
                            'ketua' => 'Ketua',
                            default => 'Pegawai',
                        } }}
                    </p>
                </div>

                <x-pasang-aplikasi />

                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <x-button type="submit" variant="ghost" size="sm">
                        <x-icon name="logout" size="sm" />
                        <span class="hidden sm:inline">Keluar</span>
                    </x-button>
                </form>
            </div>
        </div>
    </header>

    <div class="flex flex-1 flex-col md:min-h-0 md:flex-row">
        {{--
            Mobile: panel melayang tepat di bawah header, jadi tetap terlihat
            walau halaman sedang di-scroll. Desktop: menempel di kiri dan punya
            scroll sendiri, tidak ikut bergeser bersama konten.
        --}}
        <nav
            id="sidebar"
            aria-label="Menu admin"
            class="fixed inset-x-0 top-16 z-20 hidden max-h-[calc(100vh-4rem)] overflow-y-auto border-b border-gray-200 bg-white p-3 shadow-lg md:static md:z-auto md:block md:max-h-none md:w-64 md:shrink-0 md:border-r md:border-b-0 md:p-4 md:shadow-none print:static print:block"
        >
            <ul class="flex flex-col gap-1">
                @foreach ($menu as $item)
                    @php($aktif = request()->routeIs($item['pola']))
                    <li>
                        <a href="{{ route($item['route']) }}"@if ($aktif) aria-current="page" @endif class="flex items-center gap-3 rounded-md px-3 py-2 text-sm font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-700 {{ $aktif ? 'bg-brand-50 text-brand-800' : 'text-gray-700 hover:bg-gray-100 hover:text-gray-900' }}">
                            <x-icon :name="$item['icon']" />
                            {{ $item['label'] }}
                        </a>
                    </li>
                @endforeach
            </ul>
        </nav>

        <div class="flex min-w-0 flex-1 flex-col md:min-h-0 md:overflow-y-auto print:overflow-visible">
            <main class="min-w-0 flex-1 p-4 md:p-6">
                <x-flash />

                {{ $slot }}
            </main>

            <footer class="border-t border-gray-200 bg-white px-4 py-3 text-xs text-gray-600 md:px-6">
                {{ config('app.name') }} · Sistem kehadiran GPS
            </footer>
        </div>
    </div>

    <script>
        (() => {
            const tombol = document.getElementById('toggle-sidebar');
            const sidebar = document.getElementById('sidebar');

            tombol.addEventListener('click', () => {
                const sedangTerbuka = !sidebar.classList.contains('hidden');

                sidebar.classList.toggle('hidden', sedangTerbuka);
                tombol.setAttribute('aria-expanded', String(!sedangTerbuka));
                tombol.setAttribute('aria-label', sedangTerbuka ? 'Buka menu navigasi' : 'Tutup menu navigasi');
            });
        })();

        /*
         * Pintu tersembunyi koreksi presensi: Ctrl+Alt+K.
         * Tidak ada tautan di menu; halaman berikutnya tetap meminta
         * password akun admin sebelum bisa dipakai.
         */
        document.addEventListener('keydown', (event) => {
            if (event.ctrlKey && event.altKey && event.key.toLowerCase() === 'k') {
                event.preventDefault();
                window.location.assign(@js(route('admin.presensi-koreksi.index')));
            }
        });
    </script>

    @stack('scripts')
</body>
</html>
