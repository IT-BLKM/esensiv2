@php
    $ubah = $presensi !== null;
    $nilaiJam = fn (?string $jam): ?string => $jam === null || $jam === '' ? null : substr($jam, 0, 8);
@endphp

<form
    method="POST"
    action="{{ $ubah ? route('admin.presensi-koreksi.update', $presensi) : route('admin.presensi-koreksi.store') }}"
    class="flex flex-col gap-4"
>
    @csrf
    @if ($ubah)
        @method('PUT')
    @endif

    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <div>
            <label for="id_pegawai" class="block text-sm font-medium text-gray-700">Pegawai</label>
            <select
                id="id_pegawai"
                name="id_pegawai"
                class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 shadow-xs focus:border-brand-600 focus:ring-2 focus:ring-brand-600/30 focus:outline-none"
            >
                <option value="">Pilih pegawai</option>
                @foreach ($daftarPegawai as $item)
                    <option
                        value="{{ $item->id }}"
                        @selected((string) old('id_pegawai', $presensi?->id_pegawai) === (string) $item->id)
                    >{{ $item->nama }} ({{ $item->nip }})</option>
                @endforeach
            </select>
            @error('id_pegawai')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="tgl_presensi" class="block text-sm font-medium text-gray-700">Tanggal presensi</label>
            <x-input
                id="tgl_presensi"
                name="tgl_presensi"
                type="date"
                :value="old('tgl_presensi', $presensi?->tgl_presensi ? substr((string) $presensi->tgl_presensi, 0, 10) : null)"
                :invalid="$errors->has('tgl_presensi')"
                class="mt-1"
            />
            @error('tgl_presensi')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="status" class="block text-sm font-medium text-gray-700">Status</label>
            <select
                id="status"
                name="status"
                class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 shadow-xs focus:border-brand-600 focus:ring-2 focus:ring-brand-600/30 focus:outline-none"
            >
                @foreach (['hadir' => 'Hadir', 'cuti' => 'Cuti', 'sakit' => 'Sakit', 'dl' => 'Dinas luar'] as $nilai => $label)
                    <option value="{{ $nilai }}" @selected(old('status', $presensi?->status ?? 'hadir') === $nilai)>{{ $label }}</option>
                @endforeach
            </select>
            @error('status')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="id_jam_kerja" class="block text-sm font-medium text-gray-700">Shift</label>
            <select
                id="id_jam_kerja"
                name="id_jam_kerja"
                class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 shadow-xs focus:border-brand-600 focus:ring-2 focus:ring-brand-600/30 focus:outline-none"
            >
                <option value="">Tanpa shift</option>
                @foreach ($daftarShift as $item)
                    <option
                        value="{{ $item->id }}"
                        @selected((string) old('id_jam_kerja', $presensi?->id_jam_kerja) === (string) $item->id)
                    >{{ $item->kode }} — {{ $item->nama }}</option>
                @endforeach
            </select>
            @error('id_jam_kerja')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="jam_masuk" class="block text-sm font-medium text-gray-700">Jam masuk</label>
            <x-input
                id="jam_masuk"
                name="jam_masuk"
                type="time"
                step="1"
                :value="old('jam_masuk', $nilaiJam($presensi?->jam_masuk))"
                :invalid="$errors->has('jam_masuk')"
                class="mt-1"
            />
            @error('jam_masuk')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="jam_keluar" class="block text-sm font-medium text-gray-700">Jam keluar</label>
            <x-input
                id="jam_keluar"
                name="jam_keluar"
                type="time"
                step="1"
                :value="old('jam_keluar', $nilaiJam($presensi?->jam_keluar))"
                :invalid="$errors->has('jam_keluar')"
                class="mt-1"
            />
            @error('jam_keluar')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>
    </div>

    <p class="text-xs text-gray-500">
        Status selain hadir akan mengosongkan shift dan jam. Untuk status hadir, shift wajib dipilih
        agar TL/PSW dihitung dengan aturan yang benar.
    </p>

    <div class="flex items-center gap-3">
        <x-button type="submit">{{ $ubah ? 'Simpan perubahan' : 'Tambah presensi' }}</x-button>
        <a
            href="{{ route('admin.presensi-koreksi.index') }}"
            class="rounded-md text-sm font-medium text-gray-700 hover:text-gray-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gray-500"
        >Batal</a>
    </div>
</form>
