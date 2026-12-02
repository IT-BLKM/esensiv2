<x-layouts.pegawai title="Dashboard">
    <div class="flex flex-col gap-4">
        <div>
            <h1 class="text-xl font-semibold text-gray-900">Dashboard pegawai</h1>
            <p class="mt-1 text-sm text-gray-600">Rekap kehadiran hari ini dan keterlambatan Anda.</p>
        </div>

        @if ($rekap === null)
            <x-alert variant="warning" title="Data pegawai belum tersedia">
                Akun ini belum tertaut ke data pegawai, jadi rekap belum bisa dihitung.
                Hubungi administrator untuk melengkapi data.
            </x-alert>
        @else
            @php
                $hariIni = $rekap['hariIni'];
                $bulanIni = $rekap['bulanIni'];
                $tahunIni = $rekap['tahunIni'];

                $variantStatus = match ($hariIni['status']) {
                    'hadir' => 'success',
                    'cuti' => 'info',
                    'sakit' => 'warning',
                    'dl' => 'brand',
                    default => 'neutral',
                };

                $rincianBulan = [
                    ['label' => 'Hadir', 'nilai' => $bulanIni['tepatWaktu'], 'keterangan' => 'Masuk tepat waktu'],
                    ['label' => 'Terlambat', 'nilai' => $bulanIni['terlambat'], 'keterangan' => 'Masuk melewati batas shift'],
                    ['label' => 'Cuti', 'nilai' => $bulanIni['cuti'], 'keterangan' => 'Cuti disetujui'],
                    ['label' => 'Sakit', 'nilai' => $bulanIni['sakit'], 'keterangan' => 'Sakit disetujui'],
                    ['label' => 'DL', 'nilai' => $bulanIni['dl'], 'keterangan' => 'Dinas luar'],
                ];
            @endphp

            <x-card title="Presensi hari ini" :subtitle="$hariIni['labelTanggal']">
                <div class="flex flex-col gap-4">
                    <div class="flex flex-wrap items-center gap-2">
                        @if ($hariIni['status'] !== null)
                            <x-badge :variant="$variantStatus">{{ $hariIni['statusLabel'] }}</x-badge>
                        @endif
                        @if ($hariIni['terlambat'])
                            <x-badge variant="warning">Terlambat {{ $hariIni['menitTerlambat'] }} menit</x-badge>
                        @endif
                        @if ($hariIni['shift'] !== null)
                            <span class="text-xs text-gray-600">
                                {{ $hariIni['shift']['nama'] }} ({{ $hariIni['shift']['kode'] }}) · {{ $hariIni['shift']['jamMasuk'] }}–{{ $hariIni['shift']['jamPulang'] }}
                            </span>
                        @endif
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div class="rounded-lg border border-gray-200 bg-gray-50 p-3">
                            <p class="text-xs font-medium text-gray-500">Masuk</p>
                            @if ($hariIni['presensiId'] && $hariIni['fotoMasuk'])
                                <img src="{{ route('pegawai.presensi.foto', [$hariIni['presensiId'], 'masuk']) }}" alt="Foto absen masuk" class="mt-2 h-24 w-full rounded-md object-cover">
                            @else
                                <div class="mt-2 flex h-24 items-center justify-center rounded-md bg-gray-100 text-xs text-gray-400">Belum ada foto</div>
                            @endif
                            <p class="mt-2 text-sm font-semibold text-gray-900">{{ $hariIni['jamMasuk'] ?? '—' }}</p>
                        </div>
                        <div class="rounded-lg border border-gray-200 bg-gray-50 p-3">
                            <p class="text-xs font-medium text-gray-500">Pulang</p>
                            @if ($hariIni['presensiId'] && $hariIni['fotoKeluar'])
                                <img src="{{ route('pegawai.presensi.foto', [$hariIni['presensiId'], 'keluar']) }}" alt="Foto absen pulang" class="mt-2 h-24 w-full rounded-md object-cover">
                            @else
                                <div class="mt-2 flex h-24 items-center justify-center rounded-md bg-gray-100 text-xs text-gray-400">Belum ada foto</div>
                            @endif
                            <p class="mt-2 text-sm font-semibold text-gray-900">{{ $hariIni['jamKeluar'] ?? '—' }}</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-2">
                        <a href="{{ route('presensi.index') }}" class="inline-flex items-center justify-center rounded-md bg-brand-500 px-4 py-2 text-sm font-medium text-gray-900 hover:bg-brand-600 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-800 {{ $hariIni['jamMasuk'] ? 'opacity-60' : '' }}">
                            Absen Masuk
                        </a>
                        <a href="{{ route('presensi.index') }}" class="inline-flex items-center justify-center rounded-md border border-brand-600 bg-white px-4 py-2 text-sm font-medium text-brand-700 hover:bg-brand-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-700 {{ !$hariIni['jamMasuk'] || $hariIni['jamKeluar'] ? 'opacity-60' : '' }}">
                            Absen Pulang
                        </a>
                    </div>
                    @if ($hariIni['shift'] === null)
                        <p class="text-xs text-gray-500">Tidak ada shift terjadwal hari ini.</p>
                    @endif
                </div>
            </x-card>

            <x-card
                title="Rekap {{ $bulanIni['label'] }}"
                subtitle="Hadir berarti masuk tepat waktu; terlambat dihitung sebagai angka terpisah."
            >
                <dl class="grid grid-cols-2 gap-2 sm:grid-cols-5">
                    @foreach ($rincianBulan as $item)
                        <div class="rounded-md border border-gray-200 px-3 py-2">
                            <dt class="text-xs text-gray-600" title="{{ $item['keterangan'] }}">{{ $item['label'] }}</dt>
                            <dd class="mt-1 text-lg font-semibold text-gray-900">{{ $item['nilai'] }}</dd>
                        </div>
                    @endforeach
                </dl>

                <div class="mt-3 flex flex-col gap-1 rounded-md bg-gray-50 px-3 py-2 text-sm">
                    <p class="flex items-baseline justify-between gap-3">
                        <span class="text-gray-600">Terlambat bulan ini</span>
                        <span class="text-right font-semibold text-gray-900">{{ $bulanIni['totalMenitTerlambatTeks'] }}</span>
                    </p>
                    <p class="flex items-baseline justify-between gap-3">
                        <span class="text-gray-600">Terlambat tahun {{ $tahunIni['tahun'] }}</span>
                        <span class="text-right font-semibold text-gray-900">
                            {{ $tahunIni['totalMenitTerlambatTeks'] }} ({{ $tahunIni['hariTerlambat'] }} hari)
                        </span>
                    </p>
                </div>

                @if ($bulanIni['totalHari'] === 0)
                    <x-alert variant="info" class="mt-3">Belum ada presensi tercatat bulan ini.</x-alert>
                @endif
            </x-card>

            <x-card title="Histori absen {{ $bulanIni['label'] }}" subtitle="Urut dari terbaru ke terlama.">
                @if ($bulanIni['daftar'] === [])
                    <x-alert variant="info">Belum ada data histori untuk bulan ini.</x-alert>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead>
                                <tr class="text-left text-xs font-medium uppercase tracking-wide text-gray-500">
                                    <th class="px-2 py-2">Tanggal</th>
                                    <th class="px-2 py-2">Masuk</th>
                                    <th class="px-2 py-2">Pulang</th>
                                    <th class="px-2 py-2">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($bulanIni['daftar'] as $item)
                                    @php
                                        $v = match ($item['status']) {
                                            'hadir' => $item['terlambat'] ? 'warning' : 'success',
                                            'cuti' => 'info',
                                            'sakit' => 'warning',
                                            'dl' => 'brand',
                                            'belum' => 'danger',
                                            default => 'neutral',
                                        };
                                    @endphp
                                    <tr>
                                        <td class="px-2 py-2 font-medium text-gray-900">{{ $item['labelTanggal'] }}</td>
                                        <td class="px-2 py-2 text-gray-700">{{ $item['jamMasuk'] ?? '—' }}</td>
                                        <td class="px-2 py-2 text-gray-700">{{ $item['jamKeluar'] ?? '—' }}</td>
                                        <td class="px-2 py-2">
                                            <div class="flex flex-col gap-1">
                                                <x-badge :variant="$v">{{ $item['statusLabel'] }}</x-badge>
                                                @if ($item['terlambat'])
                                                    <span class="text-xs text-amber-700">Terlambat {{ $item['menitTerlambat'] }} menit</span>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-card>
        @endif
    </div>
</x-layouts.pegawai>
