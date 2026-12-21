@props([
    'name',
    'id' => null,
    'value' => [],
    'pemakaian' => [],
    'placeholder' => 'Tambah kelompok...',
    'required' => false,
])

@php
    $daftarKode = is_array($value) ? $value : explode(',', (string) $value);
    $daftarKode = array_values(array_unique(array_filter(array_map(
        fn ($kode): string => strtoupper(trim((string) $kode)),
        $daftarKode,
    ))));
    $teks = implode(',', $daftarKode);
    $id ??= 'kelompok-'.md5($name);
@endphp

<div
    data-kelompok-input
    data-pemakaian="{{ json_encode((object) $pemakaian) }}"
    {{ $attributes->class([
        'mt-1 rounded-md border border-gray-300 bg-white px-2 py-1.5 shadow-xs',
        'focus-within:border-brand-600 focus-within:ring-2 focus-within:ring-brand-600/30',
    ]) }}
>
    <div class="flex flex-wrap items-center gap-1.5">
        <span data-chip-list class="contents"></span>

        <input
            data-kode-input
            type="text"
            placeholder="{{ $placeholder }}"
            autocomplete="off"
            spellcheck="false"
            aria-label="{{ $placeholder }}"
            class="hidden min-w-28 flex-1 rounded border-0 bg-transparent px-1 py-0.5 text-sm text-gray-900 placeholder:text-gray-400 focus:ring-0 focus:outline-none"
        >

        <button
            data-tambah
            type="button"
            class="hidden rounded-md border border-brand-600 bg-white px-2 py-1 text-xs font-medium text-brand-700 hover:bg-brand-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-700"
        >Tambah</button>

        {{-- Tanpa JavaScript, input teks ini tetap bisa dipakai seperti biasa. --}}
        <input
            id="{{ $id }}"
            name="{{ $name }}"
            type="text"
            value="{{ $teks }}"
            @required($required)
            data-nilai
            class="block w-full rounded border-0 bg-transparent px-1 py-0.5 text-sm text-gray-900 focus:ring-0 focus:outline-none"
        >
    </div>

    <p data-pesan class="mt-1 hidden text-xs text-red-600"></p>

    <template data-chip-template>
        <span class="inline-flex items-center gap-1 rounded-full bg-brand-100 px-2 py-0.5 text-xs font-medium text-brand-800">
            <span data-chip-label></span>
            <button
                type="button"
                data-chip-hapus
                class="rounded-full text-brand-700 hover:text-brand-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-700"
            >&times;</button>
        </span>
    </template>
</div>
