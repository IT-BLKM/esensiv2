<x-layouts.admin title="Koreksi Presensi">
    <div class="flex flex-col gap-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold text-gray-900">Koreksi presensi</h1>
                <p class="mt-1 text-sm text-gray-600">
                    Area tersembunyi untuk menambah, mengubah, dan menghapus presensi manual.
                    Setiap perubahan tercatat di riwayat koreksi.
                </p>
            </div>
            <div class="flex items-center gap-3">
                <a
                    href="{{ route('admin.presensi-koreksi.create') }}"
                    class="rounded-md text-sm font-medium text-brand-700 hover:text-brand-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-700"
                >Tambah presensi</a>
                <form method="POST" action="{{ route('admin.presensi-koreksi.lock') }}">
                    @csrf
                    <x-button type="submit" variant="secondary" size="sm">Kunci</x-button>
                </form>
            </div>
        </div>

        <x-card>
            <form method="GET" action="{{ route('admin.presensi-koreksi.index') }}" class="flex flex-wrap items-end gap-3">
                <div class="w-full sm:w-64">
                    <label for="q" class="block text-sm font-medium text-gray-700">Cari pegawai</label>
                    <x-input id="q" name="q" :value="request('q')" placeholder="Nama atau NIP" class="mt-1" />
                </div>
                <div>
                    <label for="dari" class="block text-sm font-medium text-gray-700">Dari tanggal</label>
                    <x-input id="dari" name="dari" type="date" :value="request('dari')" class="mt-1" />
                </div>
                <div>
                    <label for="sampai" class="block text-sm font-medium text-gray-700">Sampai tanggal</label>
                    <x-input id="sampai" name="sampai" type="date" :value="request('sampai')" class="mt-1" />
                </div>
                <div>
                    <label for="status" class="block text-sm font-medium text-gray-700">Status</label>
                    <select
                        id="status"
                        name="status"
                        class="mt-1 block rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 shadow-xs focus:border-brand-600 focus:ring-2 focus:ring-brand-600/30 focus:outline-none"
                    >
                        <option value="">Semua</option>
                        @foreach (['hadir' => 'Hadir', 'cuti' => 'Cuti', 'sakit' => 'Sakit', 'dl' => 'DL'] as $nilai => $label)
                            <option value="{{ $nilai }}" @selected(request('status') === $nilai)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <x-button type="submit" variant="secondary">Cari</x-button>
            </form>
        </x-card>

        <x-card>
            <x-table>
                <thead>
                    <tr>
                        <x-table.th>Tanggal</x-table.th>
                        <x-table.th>Pegawai</x-table.th>
                        <x-table.th>Shift</x-table.th>
                        <x-table.th align="center">Masuk</x-table.th>
                        <x-table.th align="center">Keluar</x-table.th>
                        <x-table.th align="center">Status</x-table.th>
                        <x-table.th align="right">Aksi</x-table.th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($presensi as $item)
                        <tr>
                            <x-table.td>{{ \Illuminate\Support\Carbon::parse($item->tgl_presensi)->format('d-m-Y') }}</x-table.td>
                            <x-table.td>
                                <p class="font-medium text-gray-900">{{ $item->pegawai?->nama ?? '—' }}</p>
                                <p class="text-xs text-gray-500">{{ $item->pegawai?->nip }}</p>
                            </x-table.td>
                            <x-table.td>{{ $item->jamKerja?->kode ?? '—' }}</x-table.td>
                            <x-table.td align="center">{{ $item->jam_masuk ? substr((string) $item->jam_masuk, 0, 5) : '—' }}</x-table.td>
                            <x-table.td align="center">{{ $item->jam_keluar ? substr((string) $item->jam_keluar, 0, 5) : '—' }}</x-table.td>
                            <x-table.td align="center">
                                <x-badge :variant="match ($item->status) {
                                    'hadir' => 'success',
                                    'cuti' => 'info',
                                    'sakit' => 'warning',
                                    default => 'brand',
                                }">{{ ucfirst($item->status) }}</x-badge>
                            </x-table.td>
                            <x-table.td align="right">
                                <div class="flex items-center justify-end gap-2">
                                    <a
                                        href="{{ route('admin.presensi-koreksi.edit', $item) }}"
                                        class="rounded-md text-sm font-medium text-brand-700 hover:text-brand-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-700"
                                    >Ubah</a>
                                    <form
                                        method="POST"
                                        action="{{ route('admin.presensi-koreksi.destroy', $item) }}"
                                        onsubmit="return confirm(@js('Hapus presensi '.$item->pegawai?->nama.' tanggal '.$item->tgl_presensi.'? Tindakan ini tercatat di audit log.'));"
                                    >
                                        @csrf
                                        @method('DELETE')
                                        <x-button type="submit" variant="danger" size="sm">Hapus</x-button>
                                    </form>
                                </div>
                            </x-table.td>
                        </tr>
                    @empty
                        <tr>
                            <x-table.td colspan="7">Tidak ada presensi yang cocok dengan filter ini.</x-table.td>
                        </tr>
                    @endforelse
                </tbody>
            </x-table>

            <div class="mt-4">
                {{ $presensi->links() }}
            </div>
        </x-card>

        <x-card title="Riwayat koreksi terakhir" subtitle="Sepuluh perubahan terakhir di area ini.">
            <x-table>
                <thead>
                    <tr>
                        <x-table.th>Waktu</x-table.th>
                        <x-table.th>Admin</x-table.th>
                        <x-table.th>Aksi</x-table.th>
                        <x-table.th>Tanggal presensi</x-table.th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($riwayat as $log)
                        <tr>
                            <x-table.td>{{ $log->created_at?->timezone(config('presensi.zona_waktu', 'Asia/Jakarta'))->format('d-m-Y H:i T') ?? '—' }}</x-table.td>
                            <x-table.td>{{ $log->admin_nama }}</x-table.td>
                            <x-table.td>{{ ucfirst($log->aksi) }}</x-table.td>
                            <x-table.td>{{ $log->data_lama['tgl_presensi'] ?? $log->data_baru['tgl_presensi'] ?? '—' }}</x-table.td>
                        </tr>
                    @empty
                        <tr>
                            <x-table.td colspan="4">Belum ada koreksi.</x-table.td>
                        </tr>
                    @endforelse
                </tbody>
            </x-table>
        </x-card>
    </div>
</x-layouts.admin>
