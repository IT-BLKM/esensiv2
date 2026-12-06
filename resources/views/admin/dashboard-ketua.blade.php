<x-layouts.admin title="Dashboard Ketua">
    <div class="flex flex-col gap-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold text-gray-900">Dashboard Ketua</h1>
                <p class="mt-1 text-sm text-gray-600">
                    Pengajuan cuti, sakit, dan dinas luar pegawai yang menunggu keputusan Anda.
                </p>
            </div>

            <a
                href="{{ route('admin.pengajuan.index') }}"
                class="text-sm font-medium text-brand-700 hover:text-brand-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-700"
            >
                Buka panel pengajuan
            </a>
        </div>

        <div class="flex items-baseline justify-between gap-3">
            <h2 class="text-sm font-semibold text-gray-900">Menunggu keputusan</h2>
            <p class="text-xs text-gray-600">{{ $pengajuanMenunggu->count() }} pengajuan</p>
        </div>

        @if ($pengajuanMenunggu->isEmpty())
            <x-alert variant="success">Tidak ada pengajuan yang menunggu keputusan.</x-alert>
        @else
            <x-table>
                <thead>
                    <tr>
                        <x-table.th>Pegawai</x-table.th>
                        <x-table.th>Tanggal</x-table.th>
                        <x-table.th>Jenis</x-table.th>
                        <x-table.th align="right">Aksi</x-table.th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($pengajuanMenunggu as $item)
                        @php
                            $mulai = \Illuminate\Support\Carbon::parse((string) $item->tanggal_mulai)->locale('id');
                            $akhir = \Illuminate\Support\Carbon::parse((string) $item->tanggal_berakhir)->locale('id');
                        @endphp

                        <tr>
                            <x-table.td>
                                <span class="font-medium text-gray-900">{{ $item->pegawai?->nama ?? '—' }}</span>
                                <span class="block text-xs text-gray-600">{{ $item->pegawai?->nip }}</span>
                            </x-table.td>
                            <x-table.td>
                                <span class="font-medium text-gray-900">{{ $mulai->translatedFormat('d M Y') }}</span>
                                @if ($item->tanggal_mulai !== $item->tanggal_berakhir)
                                    <span class="block text-xs text-gray-600">
                                        s.d. {{ $akhir->translatedFormat('d M Y') }}
                                    </span>
                                @endif
                            </x-table.td>
                            <x-table.td>{{ $item->labelJenis() }}</x-table.td>
                            <x-table.td align="right">
                                <a
                                    href="{{ route('admin.pengajuan.show', $item) }}"
                                    class="font-medium text-brand-700 underline underline-offset-4 hover:text-brand-800"
                                >
                                    Tinjau &amp; putuskan
                                </a>
                            </x-table.td>
                        </tr>
                    @endforeach
                </tbody>
            </x-table>
        @endif
    </div>
</x-layouts.admin>
