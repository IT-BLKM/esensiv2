<x-layouts.admin title="Konfigurasi">
    <div class="flex flex-col gap-4">
        <div>
            <h1 class="text-xl font-semibold text-gray-900">Konfigurasi</h1>
            <p class="mt-1 text-sm text-gray-600">
                Jam kerja per pegawai, rolling WFH, titik lokasi kantor, dan radius absen.
            </p>
        </div>

        @if (session('success'))
            <x-alert variant="success">{{ session('success') }}</x-alert>
        @endif

        <x-card
            title="Lokasi & radius absen"
            subtitle="Semua titik terdaftar boleh dipakai absen. Server menerima bila koordinat berada di radius salah satu lokasi."
        >
            <div class="flex flex-col gap-4">
                @foreach ($lokasi as $item)
                    <div class="rounded-md border border-gray-200 p-3">
                        <form
                            method="POST"
                            action="{{ route('admin.konfigurasi.lokasi.update', $item) }}"
                            class="grid grid-cols-1 gap-3 sm:grid-cols-5 sm:items-end"
                        >
                            @csrf
                            @method('PUT')

                            <div>
                                <label for="nama-{{ $item->id }}" class="block text-sm font-medium text-gray-700">Nama</label>
                                <input
                                    id="nama-{{ $item->id }}"
                                    name="nama"
                                    type="text"
                                    required
                                    maxlength="100"
                                    value="{{ $item->nama }}"
                                    class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 shadow-xs focus:border-brand-600 focus:ring-2 focus:ring-brand-600/30 focus:outline-none"
                                >
                            </div>

                            <div>
                                <label for="latitude-{{ $item->id }}" class="block text-sm font-medium text-gray-700">Lintang</label>
                                <input
                                    id="latitude-{{ $item->id }}"
                                    name="latitude"
                                    type="number"
                                    step="any"
                                    min="-90"
                                    max="90"
                                    required
                                    value="{{ $item->latitude }}"
                                    class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 shadow-xs focus:border-brand-600 focus:ring-2 focus:ring-brand-600/30 focus:outline-none"
                                >
                            </div>

                            <div>
                                <label for="longitude-{{ $item->id }}" class="block text-sm font-medium text-gray-700">Bujur</label>
                                <input
                                    id="longitude-{{ $item->id }}"
                                    name="longitude"
                                    type="number"
                                    step="any"
                                    min="-180"
                                    max="180"
                                    required
                                    value="{{ $item->longitude }}"
                                    class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 shadow-xs focus:border-brand-600 focus:ring-2 focus:ring-brand-600/30 focus:outline-none"
                                >
                            </div>

                            <div>
                                <label for="radius-{{ $item->id }}" class="block text-sm font-medium text-gray-700">Radius (m)</label>
                                <input
                                    id="radius-{{ $item->id }}"
                                    name="radius"
                                    type="number"
                                    step="1"
                                    min="1"
                                    max="100000"
                                    required
                                    value="{{ $item->radius }}"
                                    class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 shadow-xs focus:border-brand-600 focus:ring-2 focus:ring-brand-600/30 focus:outline-none"
                                >
                            </div>

                            <div class="flex flex-wrap items-center gap-3">
                                <a
                                    href="https://www.google.com/maps/search/?api=1&amp;query={{ urlencode($item->latitude.','.$item->longitude) }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex items-center gap-1 rounded-md text-sm font-medium text-brand-700 underline underline-offset-4 hover:text-brand-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-700"
                                >Peta</a>
                                <x-button type="submit" size="sm">Simpan</x-button>
                            </div>
                        </form>

                        @if ($lokasi->count() > 1)
                            <form
                                method="POST"
                                action="{{ route('admin.konfigurasi.lokasi.destroy', $item) }}"
                                class="mt-2"
                                onsubmit="return confirm(@js('Hapus lokasi '.$item->nama.'?'));"
                            >
                                @csrf
                                @method('DELETE')
                                <x-button type="submit" variant="danger" size="sm">Hapus lokasi</x-button>
                            </form>
                        @endif
                    </div>
                @endforeach

                <div class="rounded-md border border-dashed border-gray-300 p-3">
                    <p class="text-sm font-semibold text-gray-900">Tambah lokasi</p>
                    <form
                        method="POST"
                        action="{{ route('admin.konfigurasi.lokasi.store') }}"
                        class="mt-2 grid grid-cols-1 gap-3 sm:grid-cols-5 sm:items-end"
                    >
                        @csrf

                        <div>
                            <label for="nama_baru" class="block text-sm font-medium text-gray-700">Nama</label>
                            <input
                                id="nama_baru"
                                name="nama"
                                type="text"
                                required
                                maxlength="100"
                                value="{{ old('nama') }}"
                                placeholder="Kantor Cabang"
                                class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 shadow-xs focus:border-brand-600 focus:ring-2 focus:ring-brand-600/30 focus:outline-none"
                            >
                        </div>

                        <div>
                            <label for="latitude_baru" class="block text-sm font-medium text-gray-700">Lintang</label>
                            <input
                                id="latitude_baru"
                                name="latitude"
                                type="number"
                                step="any"
                                min="-90"
                                max="90"
                                required
                                value="{{ old('latitude', config('presensi.latitude')) }}"
                                class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 shadow-xs focus:border-brand-600 focus:ring-2 focus:ring-brand-600/30 focus:outline-none"
                            >
                        </div>

                        <div>
                            <label for="longitude_baru" class="block text-sm font-medium text-gray-700">Bujur</label>
                            <input
                                id="longitude_baru"
                                name="longitude"
                                type="number"
                                step="any"
                                min="-180"
                                max="180"
                                required
                                value="{{ old('longitude', config('presensi.longitude')) }}"
                                class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 shadow-xs focus:border-brand-600 focus:ring-2 focus:ring-brand-600/30 focus:outline-none"
                            >
                        </div>

                        <div>
                            <label for="radius_baru" class="block text-sm font-medium text-gray-700">Radius (m)</label>
                            <input
                                id="radius_baru"
                                name="radius"
                                type="number"
                                step="1"
                                min="1"
                                max="100000"
                                required
                                value="{{ old('radius', config('presensi.radius')) }}"
                                class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 shadow-xs focus:border-brand-600 focus:ring-2 focus:ring-brand-600/30 focus:outline-none"
                            >
                        </div>

                        <div>
                            <x-button type="submit" size="sm">Tambahkan</x-button>
                        </div>
                    </form>
                </div>
            </div>
        </x-card>

        <x-card
            title="Batas jam terakhir absen pulang"
            subtitle="Absen pulang setelah target pulang + 60 menit tetap diterima selama belum melewati jam ini (mis. saat lembur). Kosongkan untuk memakai aturan bawaan target + 60 menit."
        >
            <form
                method="POST"
                action="{{ route('admin.konfigurasi.batas-akhir-pulang.update') }}"
                class="flex flex-col gap-4 sm:flex-row sm:items-end"
            >
                @csrf
                @method('PUT')

                <div class="w-full sm:w-48">
                    <label for="batas_akhir_pulang" class="block text-sm font-medium text-gray-700">Jam terakhir</label>
                    <input
                        id="batas_akhir_pulang"
                        name="batas_akhir_pulang"
                        type="time"
                        value="{{ old('batas_akhir_pulang', $batasAkhirPulang) }}"
                        class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 shadow-xs focus:border-brand-600 focus:ring-2 focus:ring-brand-600/30 focus:outline-none"
                    >
                    @error('batas_akhir_pulang')
                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <x-button type="submit" size="sm">Simpan batas</x-button>
            </form>

            <p class="mt-3 text-xs text-gray-500">
                Batas mengikuti tanggal jam pulang shift: shift malam yang pulang H+1 memakai jam ini pada H+1.
                Nilai yang lebih awal dari target pulang + 60 menit diabaikan.
            </p>
        </x-card>

        <x-card
            title="Rolling WFH mingguan"
            subtitle="Kelompok yang sedang WFH memakai shift JWFH; kelompok lainnya memakai JK02. Hari tanpa shift tetap mengikuti jadwal per pegawai."
        >
            @if ($shiftWfh === null || $shiftKantor === null || ! $shiftWfh->wfh)
                <x-alert variant="warning" class="mb-4">
                    Master shift WFH belum lengkap:
                    @if ($shiftWfh === null)
                        shift <strong>JWFH</strong> belum ada.
                    @elseif (! $shiftWfh->wfh)
                        shift <strong>JWFH</strong> belum ditandai "boleh WFH".
                    @endif
                    @if ($shiftKantor === null)
                        Shift <strong>JK02</strong> belum ada.
                    @endif
                    Rolling dan jadwal per tanggal tetap memakai shift terjadwal pegawai sampai master ini dilengkapi di menu Jam Kerja.
                </x-alert>
            @endif

            <form method="POST" action="{{ route('admin.konfigurasi.wfh.update') }}" class="flex flex-col gap-4">
                @csrf
                @method('PUT')

                <input type="hidden" name="wfh_aktif" value="0">
                <label for="wfh_aktif" class="flex items-start gap-2 text-sm text-gray-700">
                    <input
                        id="wfh_aktif"
                        name="wfh_aktif"
                        type="checkbox"
                        value="1"
                        @checked(old('wfh_aktif', $wfh['aktif']))
                        class="mt-0.5 h-4 w-4 rounded border-gray-300 text-brand-600 focus:ring-brand-600"
                    >
                    <span>
                        Aktifkan rolling WFH mingguan
                        <span class="mt-0.5 block text-xs text-gray-500">Pegawai tanpa kelompok tetap memakai jadwal seperti biasa.</span>
                    </span>
                </label>
                @error('wfh_aktif')
                    <p class="text-sm text-red-600">{{ $message }}</p>
                @enderror

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label for="wfh_grup" class="block text-sm font-medium text-gray-700">Daftar kelompok rolling</label>
                        <x-kelompok-input
                            id="wfh_grup"
                            name="wfh_grup"
                            :value="old('wfh_grup', $wfh['grup'])"
                            :pemakaian="$pemakaianKelompok"
                            placeholder="Tambah kelompok rolling..."
                            required
                        />
                        <p class="mt-1 text-xs text-gray-500">Urutan menentukan giliran mingguan. Tekan Enter atau koma untuk menambah.</p>
                        @error('wfh_grup')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="wfh_grup_acara" class="block text-sm font-medium text-gray-700">Kelompok acara/khusus (tidak ikut rolling)</label>
                        <x-kelompok-input
                            id="wfh_grup_acara"
                            name="wfh_grup_acara"
                            :value="old('wfh_grup_acara', $wfh['grup_acara'])"
                            :pemakaian="$pemakaianKelompok"
                            placeholder="Tambah kelompok acara..."
                        />
                        <p class="mt-1 text-xs text-gray-500">Untuk jadwal per tanggal dan penugasan. Tanda × hanya mengeluarkan dari daftar; riwayat laporan tetap tersimpan.</p>
                        @error('wfh_grup_acara')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label for="wfh_minggu_acuan" class="block text-sm font-medium text-gray-700">Minggu acuan (tanggal Senin)</label>
                        <input
                            id="wfh_minggu_acuan"
                            name="wfh_minggu_acuan"
                            type="date"
                            required
                            value="{{ old('wfh_minggu_acuan', $wfh['minggu_acuan']) }}"
                            class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 shadow-xs focus:border-brand-600 focus:ring-2 focus:ring-brand-600/30 focus:outline-none"
                        >
                        <p class="mt-1 text-xs text-gray-500">Tanggal lain akan dinormalkan ke Senin pada minggu yang sama.</p>
                        @error('wfh_minggu_acuan')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label for="wfh_kelompok_acuan" class="block text-sm font-medium text-gray-700">Kelompok WFH pada minggu acuan</label>
                        <select
                            id="wfh_kelompok_acuan"
                            name="wfh_kelompok_acuan"
                            class="mt-1 block w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 shadow-xs focus:border-brand-600 focus:ring-2 focus:ring-brand-600/30 focus:outline-none"
                        >
                            @foreach ($wfh['grup'] as $kelompok)
                                <option value="{{ $kelompok }}" @selected(old('wfh_kelompok_acuan', $wfh['kelompok_acuan']) === $kelompok)>
                                    Kelompok {{ $kelompok }}
                                </option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-gray-500">Minggu berikutnya bergiliran otomatis.</p>
                        @error('wfh_kelompok_acuan')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div class="rounded-md bg-gray-50 px-3 py-2 text-sm text-gray-700">
                    @if ($wfh['aktif'] && $wfh['kelompok_minggu_ini'] !== null)
                        Minggu ini <span class="font-semibold">kelompok {{ $wfh['kelompok_minggu_ini'] }}</span> memakai shift JWFH, kelompok lainnya memakai JK02.
                    @else
                        Rolling WFH belum aktif. Semua pegawai memakai jadwal jam kerja masing-masing.
                    @endif
                </div>

                <div>
                    <x-button type="submit" size="sm">Simpan pengaturan WFH</x-button>
                </div>
            </form>
        </x-card>

        <x-card
            title="Pola hari WFH"
            subtitle="Pilih hari saat kelompok yang mendapat giliran benar-benar WFH. Tidak ada centang = semua hari kerja."
        >
            <form method="POST" action="{{ route('admin.konfigurasi.pola-wfh.update') }}" class="flex flex-col gap-4">
                @csrf
                @method('PUT')

                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr>
                                <th class="px-2 py-1 text-left font-medium text-gray-700">Kelompok</th>
                                @foreach ($daftarHari as $hari)
                                    <th class="px-2 py-1 text-center font-medium text-gray-700">{{ $hari }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($wfh['grup'] as $kelompok)
                                <tr class="border-t border-gray-100">
                                    <td class="px-2 py-2 font-medium text-gray-900">{{ $kelompok }}</td>
                                    @foreach ($daftarHari as $hari)
                                        <td class="px-2 py-2 text-center">
                                            <input
                                                type="checkbox"
                                                name="pola[{{ $kelompok }}][]"
                                                value="{{ $hari }}"
                                                @checked(in_array($hari, old("pola.{$kelompok}", $wfh['pola'][$kelompok] ?? []), true))
                                                class="h-4 w-4 rounded border-gray-300 text-brand-600 focus:ring-brand-600"
                                            >
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @error('pola')
                    <p class="text-sm text-red-600">{{ $message }}</p>
                @enderror
                @error('pola.*')
                    <p class="text-sm text-red-600">{{ $message }}</p>
                @enderror

                <div>
                    <x-button type="submit" size="sm">Simpan pola hari</x-button>
                </div>
            </form>
        </x-card>

        <x-card
            title="Jadwal WFH per tanggal"
            subtitle="Untuk WFH satu hari tertentu, mis. 23 Desember dan 4 Januari. Jadwal ini didahulukan dari rolling mingguan: kelompok yang tercantum memakai JWFH; pegawai lain tetap memakai shift terjadwalnya (JK01 Senin-Kamis, JK02 Jumat)."
        >
            <form method="POST" action="{{ route('admin.konfigurasi.wfh-jadwal.store') }}" class="flex flex-col gap-3 sm:flex-row sm:items-end">
                @csrf

                <div>
                    <label for="jadwal_tanggal" class="block text-sm font-medium text-gray-700">Tanggal</label>
                    <input
                        id="jadwal_tanggal"
                        name="tanggal"
                        type="date"
                        required
                        value="{{ old('tanggal') }}"
                        class="mt-1 block rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 shadow-xs focus:border-brand-600 focus:ring-2 focus:ring-brand-600/30 focus:outline-none"
                    >
                    @error('tanggal')
                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="jadwal_kelompok" class="block text-sm font-medium text-gray-700">Kelompok WFH</label>
                    <select
                        id="jadwal_kelompok"
                        name="kelompok"
                        class="mt-1 block rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 shadow-xs focus:border-brand-600 focus:ring-2 focus:ring-brand-600/30 focus:outline-none"
                    >
                        @foreach ($wfh['semua_grup'] as $kelompok)
                            <option value="{{ $kelompok }}" @selected(old('kelompok') === $kelompok)>Kelompok {{ $kelompok }}</option>
                        @endforeach
                    </select>
                    @error('kelompok')
                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <x-button type="submit" size="sm">Tambahkan jadwal</x-button>
            </form>

            <div class="mt-4 overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr>
                            <th class="px-2 py-1 text-left font-medium text-gray-700">Tanggal</th>
                            <th class="px-2 py-1 text-left font-medium text-gray-700">Kelompok WFH</th>
                            <th class="px-2 py-1 text-right font-medium text-gray-700">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($jadwalWfh as $jadwal)
                            <tr class="border-t border-gray-100">
                                <td class="px-2 py-2 text-gray-900">
                                    {{ \Carbon\CarbonImmutable::parse($jadwal->tanggal)->locale('id')->translatedFormat('l, d F Y') }}
                                </td>
                                <td class="px-2 py-2 text-gray-900">Kelompok {{ $jadwal->kelompok }}</td>
                                <td class="px-2 py-2 text-right">
                                    <form method="POST" action="{{ route('admin.konfigurasi.wfh-jadwal.destroy', $jadwal) }}">
                                        @csrf
                                        @method('DELETE')
                                        <x-button type="submit" variant="danger" size="sm">Hapus</x-button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="px-2 py-2 text-gray-500">Belum ada jadwal WFH per tanggal.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($logJadwalWfh->isNotEmpty())
                <div class="mt-4">
                    <p class="text-xs font-medium text-gray-700">Riwayat perubahan terakhir</p>
                    <ul class="mt-1 space-y-1 text-xs text-gray-500">
                        @foreach ($logJadwalWfh as $log)
                            <li>
                                {{ $log->created_at?->locale('id')->translatedFormat('d M Y H:i') ?? '-' }} ·
                                {{ $log->aksi === \App\Models\WfhJadwalLog::AKSI_HAPUS ? 'Hapus' : 'Tambah' }}
                                kelompok {{ $log->kelompok }} untuk {{ \Carbon\CarbonImmutable::parse((string) $log->tanggal)->format('d/m/Y') }}
                                oleh {{ $log->admin_nama }}
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </x-card>

        <x-card
            title="Kelompok WFH pegawai"
            subtitle="Pilih pegawai, tentukan tindakan, lalu kelompok tujuan. Mode Tambah mempertahankan kelompok lama."
        >
            <form method="POST" action="{{ route('admin.konfigurasi.kelompok.update') }}" class="flex flex-col gap-4" data-form-kelompok>
                @csrf
                @method('PUT')

                <div class="flex flex-wrap items-center gap-2 text-sm text-gray-600">
                    @foreach ($kelompokTerpakai as $kelompok)
                        <span class="inline-flex items-center gap-1 rounded-full border border-gray-200 bg-white px-2.5 py-0.5">
                            <span>Kelompok {{ $kelompok }}:</span>
                            <span class="font-semibold text-gray-900">{{ $pemakaianKelompok[$kelompok]['anggota'] ?? 0 }}</span>
                            @if (! in_array($kelompok, $wfh['semua_grup'], true))
                                <span class="text-xs font-medium text-amber-700">tidak terdaftar</span>
                            @endif
                        </span>
                    @endforeach
                    <span class="inline-flex items-center gap-1 rounded-full border border-gray-200 bg-white px-2.5 py-0.5">
                        <span>Belum berkelompok:</span>
                        <span class="font-semibold text-gray-900">{{ $rekapKelompok['kosong'] ?? 0 }}</span>
                    </span>
                </div>

                @error('pegawai_ids')
                    <p class="text-sm text-red-600">{{ $message }}</p>
                @enderror
                @error('kelompok')
                    <p class="text-sm text-red-600">{{ $message }}</p>
                @enderror

                <div class="flex flex-col gap-2 lg:flex-row lg:items-center">
                    <div class="lg:w-64">
                        <label for="cari_pegawai" class="sr-only">Cari pegawai</label>
                        <input
                            id="cari_pegawai"
                            type="search"
                            data-cari-pegawai
                            placeholder="Cari nama atau NIP..."
                            class="block w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 shadow-xs placeholder:text-gray-400 focus:border-brand-600 focus:ring-2 focus:ring-brand-600/30 focus:outline-none"
                        >
                    </div>

                    @php
                        $filterChip = 'rounded-full border border-gray-300 bg-white px-3 py-1 text-xs font-medium text-gray-700 transition-colors hover:bg-gray-50 aria-pressed:border-brand-600 aria-pressed:bg-brand-100 aria-pressed:text-brand-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-700';
                    @endphp

                    <div class="flex flex-wrap gap-1.5" role="group" aria-label="Filter kelompok">
                        <button type="button" data-filter-kelompok="semua" aria-pressed="true" class="{{ $filterChip }}">Semua</button>
                        <button type="button" data-filter-kelompok="kosong" aria-pressed="false" class="{{ $filterChip }}">Belum berkelompok</button>
                        @foreach ($kelompokTerpakai as $kelompok)
                            <button type="button" data-filter-kelompok="{{ $kelompok }}" aria-pressed="false" class="{{ $filterChip }}">{{ $kelompok }}</button>
                        @endforeach
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2">
                    <label class="flex items-center gap-2">
                        <input
                            id="kelompok_pilih_tampil"
                            type="checkbox"
                            data-pilih-tampil
                            class="h-4 w-4 rounded border-gray-300 text-brand-600 focus:ring-brand-600"
                        >
                        <span class="text-sm font-medium text-gray-700">Pilih semua yang tampil</span>
                    </label>
                    <span data-jumlah-dipilih class="text-xs font-medium text-gray-500">0 pegawai dipilih</span>
                </div>

                <div class="max-h-72 overflow-y-auto rounded-md border border-gray-200 divide-y divide-gray-100">
                    @forelse ($daftarPegawai as $pegawai)
                        @php
                            $kodePegawai = $anggotaKelompok[$pegawai->id] ?? [];
                        @endphp
                        <label
                            data-baris-pegawai
                            data-nama="{{ $pegawai->nama }}"
                            data-nip="{{ $pegawai->nip }}"
                            data-kelompok="{{ implode('|', $kodePegawai) }}"
                            class="flex items-center gap-3 px-3 py-2 text-sm hover:bg-gray-50"
                        >
                            <input
                                type="checkbox"
                                name="pegawai_ids[]"
                                value="{{ $pegawai->id }}"
                                @checked(in_array($pegawai->id, old('pegawai_ids', []), true))
                                class="h-4 w-4 rounded border-gray-300 text-brand-600 focus:ring-brand-600"
                            >
                            <span class="flex-1 min-w-0">
                                <span class="font-medium text-gray-900">{{ $pegawai->nama }}</span>
                                <span class="text-xs text-gray-500"> · {{ $pegawai->nip }}</span>
                            </span>
                            @if ($kodePegawai !== [])
                                <span class="flex flex-wrap justify-end gap-1">
                                    @foreach ($kodePegawai as $kode)
                                        <x-badge :variant="in_array($kode, $wfh['semua_grup'], true) ? 'brand' : 'warning'">
                                            {{ $kode }}
                                        </x-badge>
                                    @endforeach
                                </span>
                            @else
                                <span class="text-xs text-gray-400">Belum berkelompok</span>
                            @endif
                        </label>
                    @empty
                        <p class="px-3 py-4 text-sm text-gray-500">Belum ada pegawai.</p>
                    @endforelse
                    <p data-pegawai-kosong class="hidden px-3 py-4 text-sm text-gray-500">
                        Tidak ada pegawai yang cocok dengan pencarian atau filter.
                    </p>
                </div>

                <fieldset>
                    <legend class="block text-sm font-medium text-gray-700">Tindakan</legend>
                    <div class="mt-1 grid grid-cols-1 gap-2 sm:grid-cols-3">
                        @foreach ([
                            ['nilai' => \App\Actions\Wfh\TugaskanKelompokWfhMassalAction::MODE_TAMBAH, 'label' => 'Tambah ke kelompok', 'keterangan' => 'Kelompok lama tetap dipertahankan.'],
                            ['nilai' => \App\Actions\Wfh\TugaskanKelompokWfhMassalAction::MODE_GANTI, 'label' => 'Ganti kelompok', 'keterangan' => 'Kelompok lama diganti dengan pilihan di bawah.'],
                            ['nilai' => \App\Actions\Wfh\TugaskanKelompokWfhMassalAction::MODE_LEPAS, 'label' => 'Lepas semua kelompok', 'keterangan' => 'Semua kelompok pegawai terpilih dilepas.'],
                        ] as $mode)
                            <label class="flex cursor-pointer items-start gap-2 rounded-md border border-gray-200 bg-white p-3 text-sm hover:bg-gray-50">
                                <input
                                    type="radio"
                                    name="mode"
                                    value="{{ $mode['nilai'] }}"
                                    data-mode-penugasan
                                    @checked(old('mode', \App\Actions\Wfh\TugaskanKelompokWfhMassalAction::MODE_TAMBAH) === $mode['nilai'])
                                    class="mt-0.5 h-4 w-4 border-gray-300 text-brand-600 focus:ring-brand-600"
                                >
                                <span>
                                    <span class="block font-medium text-gray-900">{{ $mode['label'] }}</span>
                                    <span class="mt-0.5 block text-xs text-gray-500">{{ $mode['keterangan'] }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                    @error('mode')
                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </fieldset>

                <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
                    <fieldset class="flex-1" data-tujuan-kelompok>
                        <legend class="block text-sm font-medium text-gray-700">Tujuan kelompok</legend>
                        <div class="mt-1 flex flex-wrap gap-2">
                            @foreach ($wfh['semua_grup'] as $kelompok)
                                {{-- `relative` wajib: input sr-only harus diposisikan terhadap label,
                                     bukan viewport, agar fokus tidak menggulir jendela desktop yang
                                     overflow-hidden (halaman bisa tampak putih kosong). --}}
                                <label class="relative cursor-pointer">
                                    <input
                                        type="checkbox"
                                        name="kelompok[]"
                                        value="{{ $kelompok }}"
                                        @checked(in_array($kelompok, old('kelompok', []), true))
                                        class="peer sr-only"
                                    >
                                    <span class="inline-flex rounded-full border border-gray-300 bg-white px-3 py-1 text-sm text-gray-700 peer-checked:border-brand-600 peer-checked:bg-brand-100 peer-checked:text-brand-800 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-brand-700">
                                        {{ $kelompok }}
                                    </span>
                                </label>
                            @endforeach
                        </div>
                        <p class="mt-1 text-xs text-gray-500">Dipakai pada mode Tambah/Ganti. Mode Lepas mengabaikan pilihan ini.</p>
                    </fieldset>
                    <x-button type="submit" size="sm" data-terapkan>Terapkan</x-button>
                </div>
            </form>
        </x-card>

        <x-card title="Jadwal jam kerja per pegawai">
            <x-table>
                <thead>
                    <tr>
                        <x-table.th>Pegawai</x-table.th>
                        @foreach ($daftarHari as $hari)
                            <x-table.th align="center">{{ $hari }}</x-table.th>
                        @endforeach
                        <x-table.th align="right">Aksi</x-table.th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($daftarPegawai as $pegawai)
                        <tr>
                            <x-table.td>
                                <div class="font-medium text-gray-900">{{ $pegawai->nama }}</div>
                                <div class="text-xs text-gray-500">{{ $pegawai->nip }}</div>
                            </x-table.td>
                            @foreach ($daftarHari as $hari)
                                @php
                                    $konfigurasi = $pegawai->konfigurasiJamKerja->firstWhere('hari', $hari);
                                    $jamKerja = $konfigurasi?->jamKerja;
                                @endphp
                                <x-table.td align="center">
                                    @if ($jamKerja)
                                        <x-badge variant="brand" title="{{ $jamKerja->nama }}">{{ $jamKerja->kode }}</x-badge>
                                    @else
                                        <span class="text-gray-400">—</span>
                                    @endif
                                </x-table.td>
                            @endforeach
                            <x-table.td align="right">
                                <a
                                    href="{{ route('admin.konfigurasi.edit', $pegawai) }}"
                                    class="rounded-md text-sm font-medium text-brand-700 hover:text-brand-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-700"
                                >Atur jadwal</a>
                            </x-table.td>
                        </tr>
                    @empty
                        <tr>
                            <x-table.td colspan="{{ count($daftarHari) + 2 }}">Belum ada pegawai.</x-table.td>
                        </tr>
                    @endforelse
                </tbody>
            </x-table>
        </x-card>
    </div>

    @vite('resources/js/konfigurasi.js')
</x-layouts.admin>
