<x-layouts.admin title="Detail Log Aktivitas">
    @php
        $waktu = $log->created_at?->timezone($zonaWaktu);
        $labelRole = match ($log->role_akun) {
            'admin' => 'Administrator',
            'ketua' => 'Ketua',
            'pegawai' => 'Pegawai',
            default => 'Tanpa akun',
        };
        $status = $log->status_http;
        $variantStatus = match (true) {
            $status === null => 'neutral',
            $status >= 500 => 'danger',
            $status >= 400 => 'warning',
            $status >= 300 => 'info',
            default => 'success',
        };
    @endphp

    <div class="flex flex-col gap-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold text-gray-900">{{ $log->deskripsi ?? 'Aktivitas' }}</h1>
                <p class="mt-1 text-sm text-gray-600">
                    {{ $waktu?->locale('id')->translatedFormat('l, d F Y H:i:s') ?? 'Waktu tidak tercatat' }} WIB
                </p>
            </div>
            <a
                href="{{ route('admin.log.index') }}"
                class="rounded-md px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 hover:text-gray-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gray-500"
            >Kembali ke log</a>
        </div>

        <x-card title="Identitas aktivitas">
            <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ([
                    ['label' => 'Akun', 'nilai' => $log->nama_akun ?? 'Tamu', 'badge' => null],
                    ['label' => 'Peran', 'nilai' => $labelRole, 'badge' => null],
                    ['label' => 'Waktu (WIB)', 'nilai' => $waktu?->format('d-m-Y H:i:s') ?? '—', 'badge' => null],
                    ['label' => 'Modul', 'nilai' => $log->modul, 'badge' => 'neutral'],
                    ['label' => 'Aksi', 'nilai' => ucfirst(str_replace('_', ' ', $log->aksi)), 'badge' => null],
                    ['label' => 'Status HTTP', 'nilai' => (string) ($status ?? '—'), 'badge' => $variantStatus],
                    ['label' => 'Metode', 'nilai' => $log->metode, 'badge' => null],
                    ['label' => 'Rute', 'nilai' => $log->rute ?? 'Tidak ada rute', 'badge' => null],
                    ['label' => 'Alamat IP', 'nilai' => $log->ip ?? '—', 'badge' => null],
                    ['label' => 'Perangkat', 'nilai' => $log->perangkat ?? 'Tidak diketahui', 'badge' => null],
                    ['label' => 'Sistem operasi', 'nilai' => $log->sistem_operasi ?? '—', 'badge' => null],
                    ['label' => 'Peramban', 'nilai' => $log->peramban ?? '—', 'badge' => null],
                ] as $item)
                    <div>
                        <dt class="text-xs font-semibold tracking-wide text-gray-500 uppercase">{{ $item['label'] }}</dt>
                        <dd class="mt-1 text-sm text-gray-900">
                            @if ($item['badge'] !== null)
                                <x-badge :variant="$item['badge']">{{ $item['nilai'] }}</x-badge>
                            @else
                                {{ $item['nilai'] }}
                            @endif
                        </dd>
                    </div>
                @endforeach
            </dl>
        </x-card>

        <x-card title="Alamat" subtitle="URL yang dibuka saat aktivitas ini terjadi.">
            <p class="font-mono text-xs break-all text-gray-700">{{ $log->url }}</p>

            @if ($log->user_agent)
                <details class="mt-3">
                    <summary class="cursor-pointer text-sm font-medium text-brand-700">User agent lengkap</summary>
                    <p class="mt-2 font-mono text-xs break-all text-gray-600">{{ $log->user_agent }}</p>
                </details>
            @endif
        </x-card>

        <x-card title="Data masukan" subtitle="Password, token, dan isi berkas tidak pernah disimpan di log.">
            @if ($log->properti)
                <pre class="max-h-96 overflow-auto rounded-md bg-gray-50 p-3 text-xs text-gray-800">{{ json_encode($log->properti, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
            @else
                <p class="text-sm text-gray-600">
                    Tidak ada data masukan (permintaan baca) atau aktivitas ini tidak membawa data.
                </p>
            @endif
        </x-card>
    </div>
</x-layouts.admin>
