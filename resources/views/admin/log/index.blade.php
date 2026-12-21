<x-layouts.admin title="Log Aktivitas">
    <div class="flex flex-col gap-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold text-gray-900">Log aktivitas</h1>
                <p class="mt-1 text-sm text-gray-600">
                    Jejak aktivitas semua pengguna: jam WIB, akun, perangkat, alamat IP, dan data yang dikirim.
                </p>
            </div>
            <p class="text-xs text-gray-600">
                Disimpan {{ $masaSimpan > 0 ? $masaSimpan.' hari' : 'selamanya' }}.
            </p>
        </div>

        <x-card title="Filter" subtitle="Saring berdasarkan teks, modul, aksi, akun, perangkat, atau rentang tanggal (WIB).">
            <form method="GET" action="{{ route('admin.log.index') }}" class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-4">
                <div class="xl:col-span-2">
                    <label for="q" class="block text-sm font-medium text-gray-700">Pencarian</label>
                    <x-input
                        id="q"
                        name="q"
                        :value="$filter['q'] ?? ''"
                        placeholder="Nama akun, deskripsi, rute, URL, atau IP"
                        class="mt-1"
                    />
                </div>

                <div>
                    <label for="modul" class="block text-sm font-medium text-gray-700">Modul</label>
                    <select
                        id="modul"
                        name="modul"
                        class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 shadow-xs focus:border-brand-600 focus:ring-2 focus:ring-brand-600/30 focus:outline-none"
                    >
                        <option value="">Semua modul</option>
                        @foreach ($daftarModul as $modul)
                            <option value="{{ $modul }}" @selected(($filter['modul'] ?? '') === $modul)>{{ $modul }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="aksi" class="block text-sm font-medium text-gray-700">Aksi</label>
                    <select
                        id="aksi"
                        name="aksi"
                        class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 shadow-xs focus:border-brand-600 focus:ring-2 focus:ring-brand-600/30 focus:outline-none"
                    >
                        <option value="">Semua aksi</option>
                        @foreach ($daftarAksi as $aksi)
                            <option value="{{ $aksi }}" @selected(($filter['aksi'] ?? '') === $aksi)>{{ ucfirst(str_replace('_', ' ', $aksi)) }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="id_user" class="block text-sm font-medium text-gray-700">Akun</label>
                    <select
                        id="id_user"
                        name="id_user"
                        class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 shadow-xs focus:border-brand-600 focus:ring-2 focus:ring-brand-600/30 focus:outline-none"
                    >
                        <option value="">Semua akun</option>
                        @foreach ($daftarPelaku as $pelaku)
                            <option value="{{ $pelaku->id }}" @selected((string) ($filter['id_user'] ?? '') === (string) $pelaku->id)>{{ $pelaku->nama }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="perangkat" class="block text-sm font-medium text-gray-700">Perangkat</label>
                    <select
                        id="perangkat"
                        name="perangkat"
                        class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 shadow-xs focus:border-brand-600 focus:ring-2 focus:ring-brand-600/30 focus:outline-none"
                    >
                        <option value="">Semua perangkat</option>
                        @foreach ($daftarPerangkat as $perangkat)
                            <option value="{{ $perangkat }}" @selected(($filter['perangkat'] ?? '') === $perangkat)>{{ $perangkat }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="dari" class="block text-sm font-medium text-gray-700">Dari tanggal</label>
                    <x-input type="date" id="dari" name="dari" :value="$filter['dari'] ?? ''" :invalid="$errors->has('dari')" class="mt-1" />
                    @error('dari')
                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="sampai" class="block text-sm font-medium text-gray-700">Sampai tanggal</label>
                    <x-input type="date" id="sampai" name="sampai" :value="$filter['sampai'] ?? ''" :invalid="$errors->has('sampai')" class="mt-1" />
                    @error('sampai')
                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex items-end gap-2 md:col-span-2 xl:col-span-4">
                    <x-button type="submit" variant="primary" size="sm">Tampilkan</x-button>
                    @if (array_filter($filter) !== [])
                        <a
                            href="{{ route('admin.log.index') }}"
                            class="px-3 py-2 text-sm font-medium text-gray-700 hover:text-gray-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gray-500"
                        >Reset</a>
                    @endif
                </div>
            </form>
        </x-card>

        <x-card>
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 class="text-sm font-semibold text-gray-900">Daftar aktivitas</h2>
                <p class="text-xs text-gray-600">
                    {{ $log->total() }} baris · halaman {{ $log->currentPage() }} dari {{ max(1, $log->lastPage()) }}
                </p>
            </div>

            @if ($log->isEmpty())
                <div class="mt-3">
                    <x-alert variant="info">
                        Belum ada aktivitas yang cocok dengan filter ini.
                    </x-alert>
                </div>
            @else
                <div class="mt-3">
                    <x-table>
                        <thead>
                            <tr>
                                <x-table.th>Waktu (WIB)</x-table.th>
                                <x-table.th>Akun</x-table.th>
                                <x-table.th>Aktivitas</x-table.th>
                                <x-table.th>Perangkat</x-table.th>
                                <x-table.th>IP</x-table.th>
                                <x-table.th align="center">Status</x-table.th>
                                <x-table.th align="right">Detail</x-table.th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($log as $baris)
                                @php
                                    $waktu = $baris->created_at?->timezone($zonaWaktu);
                                    $status = $baris->status_http;
                                    $variantStatus = match (true) {
                                        $status === null => 'neutral',
                                        $status >= 500 => 'danger',
                                        $status >= 400 => 'warning',
                                        $status >= 300 => 'info',
                                        default => 'success',
                                    };
                                    $variantAksi = match ($baris->aksi) {
                                        'login_gagal', 'tolak', 'hapus' => 'danger',
                                        'login', 'setujui', 'tambah' => 'success',
                                        'ubah', 'kunci', 'kunci_koreksi', 'tangguhkan' => 'warning',
                                        'logout' => 'neutral',
                                        default => 'info',
                                    };
                                    $labelRole = match ($baris->role_akun) {
                                        'admin' => 'Administrator',
                                        'ketua' => 'Ketua',
                                        'pegawai' => 'Pegawai',
                                        default => 'Tanpa akun',
                                    };
                                @endphp
                                <tr>
                                    <x-table.td>
                                        <span class="font-medium text-gray-900">{{ $waktu?->format('d-m-Y') ?? '—' }}</span>
                                        <span class="block text-xs text-gray-600">{{ $waktu?->format('H:i:s') ?? '—' }} WIB</span>
                                    </x-table.td>
                                    <x-table.td>
                                        <span class="font-medium text-gray-900">{{ $baris->nama_akun ?? 'Tamu' }}</span>
                                        <span class="block text-xs text-gray-600">{{ $labelRole }}</span>
                                    </x-table.td>
                                    <x-table.td>
                                        <span class="font-medium text-gray-900">{{ $baris->deskripsi ?? 'Aktivitas' }}</span>
                                        <span class="mt-1 flex flex-wrap items-center gap-1">
                                            <x-badge variant="neutral">{{ $baris->modul }}</x-badge>
                                            <x-badge :variant="$variantAksi">{{ ucfirst(str_replace('_', ' ', $baris->aksi)) }}</x-badge>
                                            @if ($baris->rute)
                                                <span class="font-mono text-xs text-gray-500">{{ $baris->rute }}</span>
                                            @endif
                                        </span>
                                    </x-table.td>
                                    <x-table.td>
                                        <span class="text-sm text-gray-900">{{ $baris->perangkat ?? 'Tidak diketahui' }}</span>
                                        <span class="block text-xs text-gray-600">{{ $baris->peramban ?? '—' }} · {{ $baris->sistem_operasi ?? '—' }}</span>
                                    </x-table.td>
                                    <x-table.td>
                                        <span class="font-mono text-xs text-gray-700">{{ $baris->ip ?? '—' }}</span>
                                    </x-table.td>
                                    <x-table.td align="center">
                                        <x-badge :variant="$variantStatus">{{ $status ?? '—' }}</x-badge>
                                    </x-table.td>
                                    <x-table.td align="right">
                                        <a
                                            href="{{ route('admin.log.show', $baris) }}"
                                            class="text-sm font-medium text-brand-700 underline underline-offset-4 hover:text-brand-800"
                                        >Lihat</a>
                                    </x-table.td>
                                </tr>
                            @endforeach
                        </tbody>
                    </x-table>
                </div>

                <div class="mt-4">
                    {{ $log->links() }}
                </div>
            @endif
        </x-card>
    </div>
</x-layouts.admin>
