<x-layouts.admin title="Ubah Presensi">
    <div class="flex flex-col gap-4">
        <div>
            <h1 class="text-xl font-semibold text-gray-900">Ubah presensi</h1>
            <p class="mt-1 text-sm text-gray-600">
                {{ $presensi->pegawai?->nama }} · {{ $presensi->pegawai?->nip }} ·
                {{ \Illuminate\Support\Carbon::parse($presensi->tgl_presensi)->format('d-m-Y') }}
            </p>
        </div>

        <x-alert variant="warning" title="Perubahan tercatat">
            Data lama dan baru disimpan di riwayat koreksi atas nama akun admin Anda.
        </x-alert>

        <x-card>
            @include('admin.presensi-koreksi._form', [
                'presensi' => $presensi,
                'daftarPegawai' => $daftarPegawai,
                'daftarShift' => $daftarShift,
            ])
        </x-card>
    </div>
</x-layouts.admin>
