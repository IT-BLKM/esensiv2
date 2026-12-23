<x-layouts.pegawai title="Presensi">
    @if ($hariIni === null)
        <div class="flex flex-col gap-4">
            <div>
                <h1 class="text-xl font-semibold text-gray-900">Presensi</h1>
                <p class="mt-1 text-sm text-gray-600">Absen masuk dan pulang dengan foto, lokasi GPS, dan verifikasi wajah.</p>
            </div>

            <x-alert variant="warning" title="Data pegawai belum tersedia">
                Akun ini belum tertaut ke data pegawai, jadi presensi belum bisa dilakukan.
                Hubungi administrator untuk melengkapi data.
            </x-alert>
        </div>
    @else
        @php
            $shift = $hariIni['shift'];
            $status = $hariIni['status'];
            $jamMasuk = $hariIni['jamMasuk'];
            $jamKeluar = $hariIni['jamKeluar'];
            $dlSetengah = $pengajuanDl !== null
                && $pengajuanDl->jenis === 'dl'
                && $pengajuanDl->mode_dl === 'setengah';
            $periodeTerkunci = $periodeTerkunci ?? false;
            $mintaPulangUlang = $mintaPulangUlang ?? false;
            $penggantian = $hariIni['penggantian'] ?? null;

            if ($status !== null && $status !== 'hadir') {
                $mode = 'libur';
                $labelStatus = $hariIni['statusLabel'];
                $variantStatus = match ($status) {
                    'cuti' => 'info',
                    'sakit' => 'warning',
                    'dl' => 'brand',
                    default => 'neutral',
                };
            } elseif ($jamKeluar !== null) {
                $mode = 'selesai';
                $labelStatus = 'Presensi selesai';
                $variantStatus = 'success';
            } elseif ($periodeTerkunci) {
                $mode = 'terkunci';
                $labelStatus = 'Periode TUKIN terkunci';
                $variantStatus = 'warning';
            } elseif (($hariIni['hariLibur'] ?? false) && $status === null) {
                $mode = 'libur-nasional';
                $labelStatus = 'Hari libur';
                $variantStatus = 'info';
            } elseif ($shift === null) {
                $mode = 'tanpa-shift';
                $labelStatus = 'Tidak ada shift';
                $variantStatus = 'neutral';
            } elseif ($status === 'hadir' && $jamMasuk === null) {
                $mode = 'data-tidak-lengkap';
                $labelStatus = 'Data tidak lengkap';
                $variantStatus = 'danger';
            } elseif ($jamMasuk !== null) {
                $mode = 'keluar';
                $labelStatus = 'Sudah masuk';
                $variantStatus = 'success';
            } else {
                $mode = 'masuk';
                $labelStatus = 'Belum absen';
                $variantStatus = 'neutral';
            }

            if ($dlSetengah) {
                if ($status === 'hadir' && $jamMasuk !== null) {
                    $mode = 'dl-setengah-selesai';
                    $labelStatus = 'DL setengah selesai';
                    $variantStatus = 'success';
                } elseif ($shift !== null && $status === null) {
                    $mode = 'dl-setengah';
                    $labelStatus = 'DL setengah hari';
                    $variantStatus = 'info';
                }
            }

            /*
             * Absen pulang ulang hanya ditawarkan bila penggantian
             * keterlambatan belum terpenuhi dan periode TUKIN masih terbuka.
             * Halaman baru masuk mode absen ulang setelah tombolnya ditekan
             * agar kamera tidak menyala otomatis saat sekadar melihat status.
             */
            $bolehPulangUlang = $mode === 'selesai'
                && ! $periodeTerkunci
                && $penggantian !== null
                && ($penggantian['bisaDiganti'] ?? false)
                && ! ($penggantian['terpenuhi'] ?? false);

            if ($bolehPulangUlang && $mintaPulangUlang) {
                $mode = 'keluar-ulang';
                $labelStatus = 'Absen pulang ulang';
                $variantStatus = 'warning';
            }

            /*
             * Absen masuk setelah akhir_masuk tetap diterima (#159), tapi
             * pegawai perlu tahu bahwa jam masuknya akan tercatat terlambat.
             */
            $akhirMasuk = $shift['akhirMasuk'] ?? null;
            $telatMasuk = $mode === 'masuk'
                && $shift !== null
                && is_string($akhirMasuk)
                && $akhirMasuk !== '-'
                && \Illuminate\Support\Carbon::now(config('presensi.zona_waktu', 'Asia/Jakarta'))->format('H:i') > $akhirMasuk;

            $bisaAbsen = in_array($mode, ['masuk', 'keluar', 'keluar-ulang', 'dl-setengah'], true);
            $jenisPresensi = in_array($mode, ['keluar', 'keluar-ulang'], true) ? 'keluar' : 'masuk';
            $labelTombol = match ($mode) {
                'masuk' => $telatMasuk ? 'Absen Masuk (Telat)' : 'Absen Masuk',
                'keluar' => 'Absen Pulang',
                'keluar-ulang' => 'Absen Pulang Ulang',
                'dl-setengah' => 'Absen Sekali',
                default => 'Absen tidak tersedia',
            };

            $alasanTombol = match ($mode) {
                'masuk', 'keluar', 'keluar-ulang' => 'Kamera dan lokasi aktif otomatis. Izinkan aksesnya, lalu hadapkan wajah untuk mengaktifkan tombol.',
                'dl-setengah' => 'DL setengah hari: cukup absen sekali hari ini, tanpa absen pulang.',
                'dl-setengah-selesai' => 'Absen DL setengah hari sudah tercatat; absen pulang tidak diperlukan.',
                'tanpa-shift' => 'Tidak ada shift terjadwal hari ini.',
                'terkunci' => 'Periode TUKIN bulan ini sudah dikunci oleh admin.',
                'libur-nasional' => 'Hari ini hari libur nasional, jadi absen tidak diperlukan.',
                'libur' => 'Hari ini tercatat '.$labelStatus.'.',
                'selesai' => 'Presensi hari ini sudah lengkap.',
                default => 'Data presensi hari ini tidak lengkap.',
            };
        @endphp

        <div
            id="halaman-presensi"
            class="flex flex-col gap-4"
            data-mode="{{ $mode }}"
            data-bisa-absen="{{ $bisaAbsen ? '1' : '0' }}"
            data-auto-kamera="{{ $bisaAbsen ? '1' : '0' }}"
            data-kantor="{{ $kantorJson }}"
            data-models-url="{{ asset('models') }}"
            data-store-url="{{ route('presensi.store') }}"
            data-presensi-url="{{ route('presensi.index') }}"
            data-pulang-ulang="{{ $mode === 'keluar-ulang' ? '1' : '0' }}"
            data-jam-pulang="{{ $shift['jamPulang'] ?? '' }}"
            data-batas-awal-pulang="{{ $hariIni['batasAkhirPulang'] ?? '' }}"
            data-wfh="{{ ($shift['wfh'] ?? false) ? '1' : '0' }}"
            data-zona-waktu="{{ config('presensi.zona_waktu', 'Asia/Jakarta') }}"
        >
            <div class="flex items-center justify-between gap-2">
                <h1 class="text-lg font-semibold text-gray-900">Presensi</h1>
                <x-badge :variant="$variantStatus">{{ $labelStatus }}</x-badge>
            </div>
            <p class="sr-only">Foto dan lokasi divalidasi ulang di server sebelum disimpan. Wajah wajib terdeteksi.</p>

            {{--
                Kamera dan tombol absen ditaruh paling atas tanpa header kartu agar
                preview, status wajah, status radius, dan tombol absen muat satu
                layar ponsel tanpa scroll (#170). Detail ringkasan ada di bawah.
            --}}
            <section class="rounded-lg border border-gray-200 bg-white p-3 shadow-sm" aria-label="Kamera dan absen">
                <div class="flex flex-col gap-2">
                    {{--
                        Tinggi frame = fraksi viewport (bukan rasio aspek), supaya frame kamera
                        dan tombol absen selalu terlihat satu layar tanpa scroll (#157/#170):
                        terlalu kecil sulit memosisikan wajah, terlalu besar menenggelamkan tombol.
                    --}}
                    <div class="relative h-[36svh] min-h-44 max-h-64 overflow-hidden rounded-md bg-gray-900">
                        <video
                            id="video-presensi"
                            class="h-full w-full -scale-x-100 object-cover object-center"
                            autoplay
                            playsinline
                            muted
                        ></video>

                        <div
                            id="placeholder-kamera"
                            class="absolute inset-0 flex flex-col items-center justify-center gap-2 px-6 text-center text-sm text-gray-200"
                        >
                            <x-icon name="presensi" size="lg" />
                            <p>Kamera belum aktif.</p>
                        </div>

                        <div class="pointer-events-none absolute inset-0 flex items-end justify-center pb-3">
                            <span class="rounded-full bg-gray-900/70 px-3 py-1 text-xs text-white">Posisikan wajah di tengah bingkai</span>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-x-2 gap-y-1">
                        <p id="status-wajah" class="text-xs text-gray-600" role="status" aria-live="polite">Kamera belum aktif.</p>
                        <span id="teks-radius" class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-700">Lokasi belum diambil</span>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <x-button type="button" id="tombol-kamera" variant="secondary" size="sm">Nyalakan kamera</x-button>
                        <span id="petunjuk-kamera" class="text-xs text-gray-500">Kamera mencoba aktif otomatis saat halaman dibuka.</span>
                    </div>

                    <x-alert id="pesan-kamera" variant="danger" class="hidden" role="alert"></x-alert>
                    <x-alert id="pesan-model" variant="danger" class="hidden" role="alert">
                        Deteksi wajah wajib aktif. Muat ulang model deteksi lalu coba lagi.
                    </x-alert>
                    <div id="wadah-muat-model" class="hidden">
                        <x-button type="button" id="tombol-muat-model" variant="secondary" size="sm">Muat ulang model wajah</x-button>
                    </div>

                    @if ($telatMasuk)
                        <x-alert variant="warning">Batas absen masuk pukul {{ $shift['akhirMasuk'] }} sudah lewat; absen akan tercatat terlambat.</x-alert>
                    @endif

                    @if ($mode === 'keluar-ulang')
                        <x-alert variant="warning" title="Absen pulang ulang">
                            Absen pulang baru akan menggantikan absen pulang pukul
                            <strong>{{ $jamKeluar }}</strong>, termasuk foto dan koordinat sebelumnya.
                            @if (($penggantian['targetPulang'] ?? null) !== null)
                                Target penggantian keterlambatan:
                                <strong>{{ \Illuminate\Support\Carbon::parse($penggantian['targetPulang'])->format('H:i') }}</strong>.
                            @endif
                        </x-alert>
                    @endif

                    <form id="form-presensi" method="POST" action="{{ route('presensi.store') }}" class="flex flex-col gap-2">
                        @csrf

                        <input type="hidden" name="jenis" id="input-jenis" value="{{ $jenisPresensi }}">
                        <input type="hidden" name="foto" id="input-foto">
                        <input type="hidden" name="koordinat" id="input-koordinat">
                        <input type="hidden" name="akurasi" id="input-akurasi">
                        <input type="hidden" name="konfirmasi_pulang_cepat" id="input-konfirmasi-pulang-cepat" value="0">

                        <div class="flex flex-wrap items-center gap-2">
                            <x-button
                                type="submit"
                                id="tombol-absen"
                                variant="primary"
                                disabled
                                aria-describedby="alasan-tombol"
                            >{{ $labelTombol }}</x-button>

                            <p id="alasan-tombol" class="text-xs text-gray-600">{{ $alasanTombol }}</p>
                        </div>

                        <x-alert id="pesan-presensi" variant="info" class="hidden" role="status" aria-live="polite"></x-alert>
                    </form>
                </div>
            </section>

            <x-card title="Status hari ini" :subtitle="$hariIni['labelTanggal']">
                <div class="flex flex-col gap-3">
                    <div class="flex flex-wrap items-center gap-2">
                        <x-badge :variant="$variantStatus">{{ $labelStatus }}</x-badge>

                        @if ($hariIni['terlambat'])
                            <x-badge variant="warning">Terlambat {{ $hariIni['menitTerlambat'] }} menit</x-badge>
                        @endif

                        @if ($shift !== null)
                            <span class="text-xs text-gray-600">
                                {{ $shift['nama'] }} ({{ $shift['kode'] }}) · {{ $shift['jamMasuk'] }}–{{ $shift['jamPulang'] }}
                            </span>

                            @if ($shift['wfh'] ?? false)
                                <x-badge variant="info">WFH</x-badge>
                            @endif
                        @endif
                    </div>

                    @php
                        $formatJamGanti = fn (?string $jam): ?string => $jam === null
                            ? null
                            : \Illuminate\Support\Carbon::parse($jam)->format('H:i');
                    @endphp

                    @if ($penggantian !== null && $jamMasuk !== null)
                        @if (! $penggantian['bisaDiganti'])
                            <x-alert variant="danger" title="Tidak bisa diganti">
                                Terlambat {{ $penggantian['menitTerlambat'] }} menit — melebihi batas 30 menit.
                                Potongan keterlambatan tetap dihitung sesuai tingkat TL.
                            </x-alert>
                        @elseif ($penggantian['terpenuhi'])
                            <x-alert variant="success" title="Keterlambatan sudah diganti">
                                Terlambat {{ $penggantian['menitTerlambat'] }} menit dan pulang pukul
                                {{ $formatJamGanti($penggantian['jamSelesai']) }}. Potongan TL tidak berlaku.
                            </x-alert>
                        @elseif ($jamKeluar === null)
                            <x-alert variant="warning" title="Absen pulang pengganti">
                                Terlambat {{ $penggantian['menitTerlambat'] }} menit. Absen pulang minimal
                                <strong>{{ $formatJamGanti($penggantian['targetPulang']) }}</strong>
                                agar keterlambatan tidak dipotong.
                            </x-alert>
                        @else
                            <x-alert variant="warning" title="Penggantian belum terpenuhi">
                                Pulang pukul {{ $formatJamGanti($penggantian['jamSelesai']) }} belum mencapai
                                target {{ $formatJamGanti($penggantian['targetPulang']) }}. Potongan TL tetap dihitung.
                            </x-alert>
                        @endif
                    @endif

                    @if ($jamMasuk !== null || $jamKeluar !== null)
                        <dl class="grid grid-cols-2 gap-2 text-sm">
                            <div class="rounded-md bg-gray-50 px-3 py-2">
                                <dt class="text-xs text-gray-600">Jam masuk</dt>
                                <dd class="font-medium text-gray-900">{{ $jamMasuk ?? '—' }}</dd>
                            </div>
                            <div class="rounded-md bg-gray-50 px-3 py-2">
                                <dt class="text-xs text-gray-600">Jam keluar</dt>
                                <dd class="font-medium text-gray-900">{{ $jamKeluar ?? '—' }}</dd>
                            </div>
                        </dl>
                    @endif

                    @if ($mode === 'dl-setengah')
                        <x-alert variant="info">
                            Hari ini Anda tercatat <strong>Dinas Luar setengah hari</strong>.
                            Cukup absen sekali kapan saja sampai jam pulang; absen pulang tidak diperlukan
                            dan keterlambatan tidak dihitung.
                        </x-alert>
                    @elseif ($mode === 'dl-setengah-selesai')
                        <x-alert variant="success">
                            Absen Dinas Luar setengah hari sudah tercatat. Tidak perlu absen pulang.
                        </x-alert>
                    @elseif ($mode === 'tanpa-shift')
                        <x-alert variant="info">
                            Tidak ada shift terjadwal hari ini, jadi tombol absen dinonaktifkan.
                            Hubungi administrator bila jadwal ini keliru.
                        </x-alert>
                    @elseif ($mode === 'terkunci')
                        <x-alert variant="warning">
                            Periode TUKIN bulan ini sudah dikunci. Presensi tidak dapat diubah;
                            hubungi admin bila ada data yang perlu dikoreksi.
                        </x-alert>
                    @elseif ($mode === 'libur-nasional')
                        <x-alert variant="info">
                            Hari ini adalah <strong>hari libur nasional</strong>, jadi absen tidak diperlukan
                            dan tombol absen dinonaktifkan.
                        </x-alert>
                    @elseif ($mode === 'libur')
                        <x-alert variant="info">
                            Hari ini Anda tercatat <strong>{{ $labelStatus }}</strong> yang sudah disetujui,
                            jadi tidak perlu melakukan absen.
                        </x-alert>
                    @elseif ($mode === 'selesai')
                        <x-alert variant="success">
                            Presensi hari ini sudah lengkap. Terima kasih.
                        </x-alert>
                        @if ($bolehPulangUlang)
                            <div class="flex flex-col gap-3 rounded-md border border-amber-200 bg-amber-50 p-3 sm:flex-row sm:items-center sm:justify-between">
                                <p class="text-sm text-amber-800">
                                    Penggantian keterlambatan belum terpenuhi. Absen pulang ulang akan menggantikan
                                    jam pulang pukul {{ $jamKeluar }} beserta foto dan koordinatnya.
                                </p>
                                <a
                                    href="{{ route('presensi.index', ['absen_pulang_ulang' => 1]) }}"
                                    class="inline-flex shrink-0 items-center justify-center gap-2 rounded-md bg-brand-500 px-4 py-2 text-sm font-medium whitespace-nowrap text-gray-900 transition-colors hover:bg-brand-600 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-800"
                                >Absen Pulang Ulang</a>
                            </div>
                        @endif
                    @elseif ($mode === 'keluar-ulang')
                        <x-alert variant="info">
                            Absen pulang ulang belum disimpan. Setelah berhasil, jam keluar, foto, dan koordinat
                            lama akan diganti dengan data baru.
                        </x-alert>
                    @elseif ($mode === 'data-tidak-lengkap')
                        <x-alert variant="danger">
                            Baris presensi hari ini ada, tetapi jam masuknya tidak tercatat.
                            Hubungi administrator sebelum mencoba absen lagi.
                        </x-alert>
                    @endif
                </div>
            </x-card>

            <x-card
                title="Lokasi Anda"
                :subtitle="($shift['wfh'] ?? false)
                    ? 'Shift WFH — lokasi tetap direkam untuk riwayat, radius kantor tidak berlaku.'
                    : 'Lokasi diambil otomatis. Server tetap memvalidasi radius.'"
            >
                <div class="flex flex-col gap-3">
                    <div
                        id="peta-presensi"
                        class="h-48 w-full rounded-md border border-gray-200 bg-gray-100"
                        role="img"
                        aria-label="Peta lokasi kantor dan posisi Anda"
                    ></div>

                    <dl class="grid grid-cols-2 gap-2 text-sm sm:grid-cols-3">
                        <div class="rounded-md bg-gray-50 px-3 py-2">
                            <dt class="text-xs text-gray-600">Koordinat</dt>
                            <dd id="teks-koordinat" class="text-xs font-medium text-gray-900">Belum diambil</dd>
                        </div>
                        <div class="rounded-md bg-gray-50 px-3 py-2">
                            <dt class="text-xs text-gray-600">Jarak ke kantor</dt>
                            <dd id="teks-jarak" class="text-xs font-medium text-gray-900">—</dd>
                        </div>
                        <div class="rounded-md bg-gray-50 px-3 py-2">
                            <dt class="text-xs text-gray-600">Akurasi</dt>
                            <dd id="teks-akurasi" class="text-xs font-medium text-gray-900">—</dd>
                        </div>
                    </dl>

                    <div class="flex flex-wrap items-center gap-2">
                        <x-button type="button" id="tombol-lokasi" variant="secondary" size="sm">Minta izin lokasi</x-button>
                        <p class="text-xs text-gray-500">Jika browser belum memberi izin, tekan tombol ini lalu pilih Izinkan.</p>
                    </div>

                    <x-alert id="pesan-lokasi" variant="danger" class="hidden" role="alert"></x-alert>
                </div>
            </x-card>

            {{--
                Overlay hasil presensi (#158): sukses/gagal tampil menonjol di tengah layar
                supaya pegawai sempat membacanya. Tersembunyi sampai presensi.js mengisinya.
            --}}
            <div
                id="overlay-presensi"
                class="fixed inset-0 z-50 hidden items-center justify-center bg-gray-900/60 p-4"
                role="alertdialog"
                aria-modal="true"
                aria-labelledby="overlay-presensi-judul"
                aria-describedby="overlay-presensi-pesan"
            >
                <div class="w-full max-w-sm rounded-lg bg-white p-6 shadow-xl">
                    <div class="flex items-start gap-3">
                        <span id="overlay-presensi-ikon-sukses" class="hidden shrink-0 text-green-600">
                            <svg class="h-10 w-10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M4.5 12.5 9.5 17.5 19.5 7" />
                            </svg>
                        </span>
                        <span id="overlay-presensi-ikon-gagal" class="hidden shrink-0 text-red-600">
                            <svg class="h-10 w-10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M6.5 6.5l11 11M17.5 6.5l-11 11" />
                            </svg>
                        </span>
                        <div class="min-w-0">
                            <h2 id="overlay-presensi-judul" class="text-base font-semibold text-gray-900"></h2>
                            <p id="overlay-presensi-pesan" class="mt-1 text-sm text-gray-600"></p>
                        </div>
                    </div>

                    {{--
                        Tawaran portal e-Kinerja setelah absen pulang berhasil.
                        Ditampilkan presensi.js; tautan dibuka di tab baru.
                    --}}
                    <div
                        id="overlay-presensi-ekinerja"
                        class="mt-4 hidden rounded-md border border-brand-200 bg-brand-50 p-3"
                    >
                        <p class="text-sm font-medium text-gray-900">
                            Absen pulang tercatat. Ingin membuka portal e-Kinerja sekarang?
                        </p>
                        <div class="mt-3 flex flex-wrap justify-end gap-2">
                            <x-button type="button" id="overlay-presensi-ekinerja-nanti" variant="secondary" size="sm">
                                Tidak, nanti
                            </x-button>
                            <a
                                id="overlay-presensi-ekinerja-buka"
                                href="{{ config('presensi.ekinerja_url') }}"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex items-center justify-center gap-2 rounded-md bg-brand-500 px-3 py-1.5 text-sm font-medium whitespace-nowrap text-gray-900 transition-colors hover:bg-brand-600 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-800"
                            >Buka e-Kinerja</a>
                        </div>
                    </div>

                    <div class="mt-5 flex justify-end">
                        <x-button type="button" id="overlay-presensi-tutup" variant="primary" size="sm">Tutup</x-button>
                    </div>
                </div>
            </div>
        </div>

        @push('scripts')
            @vite('resources/js/presensi.js')
        @endpush
    @endif
</x-layouts.pegawai>
