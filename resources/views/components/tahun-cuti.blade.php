{{--
    Label tahun cuti relatif: N (tahun berjalan), N-1, N-2, ...
    Tahun aslinya tetap tersedia lewat atribut title.
--}}
@props([
    'tahun',
    'acuan',
])

@php
    $selisih = (int) $acuan - (int) $tahun;

    $label = match (true) {
        $selisih === 0 => 'N',
        $selisih > 0 => 'N-'.$selisih,
        default => 'N+'.abs($selisih),
    };
@endphp

<span {{ $attributes->merge(['title' => 'Tahun '.$tahun]) }}>{{ $label }}</span>
