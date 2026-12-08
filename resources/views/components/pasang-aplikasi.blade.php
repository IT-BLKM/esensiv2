{{--
    Tombol pasang PWA. Disembunyikan oleh pwa.js sampai browser menyatakan
    aplikasi bisa dipasang (Chrome/Edge) atau saat dibuka di iOS, yang perlu
    instruksi manual "Tambah ke Layar Utama".
--}}
<div data-pwa-install-wrap class="hidden">
    <x-button
        type="button"
        variant="ghost"
        size="sm"
        data-pwa-install
        aria-label="Pasang aplikasi di perangkat"
    >
        <x-icon name="download" size="sm" />
    </x-button>
</div>

<div
    data-pwa-ios-hint
    class="fixed inset-x-4 bottom-24 z-40 hidden rounded-xl border border-gray-200 bg-white p-4 text-sm text-gray-700 shadow-lg"
>
    <p class="font-semibold text-gray-900">Pasang Esensi di iPhone</p>
    <ol class="mt-2 list-decimal space-y-1 pl-5">
        <li>Buka menu <strong>Bagikan</strong> di Safari.</li>
        <li>Pilih <strong>Tambah ke Layar Utama</strong>.</li>
        <li>Ketuk <strong>Tambah</strong>.</li>
    </ol>
</div>
