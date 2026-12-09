<x-layouts.admin title="Tambah Presensi">
    <div class="flex flex-col gap-4">
        <div>
            <h1 class="text-xl font-semibold text-gray-900">Tambah presensi manual</h1>
            <p class="mt-1 text-sm text-gray-600">
                Gunakan hanya untuk mengoreksi absen yang gagal di aplikasi. Isian ini langsung memengaruhi
                laporan dan TUKIN pegawai.
            </p>
        </div>

        <x-card>
            @include('admin.presensi-koreksi._form', [
                'presensi' => null,
                'daftarPegawai' => $daftarPegawai,
                'daftarShift' => $daftarShift,
            ])
        </x-card>
    </div>
</x-layouts.admin>
