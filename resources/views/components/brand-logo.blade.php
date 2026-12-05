@props([
    'variant' => 'dark-text',
    'size' => 'md',
])

@php
    // Warna sesuai docs/DESIGN-LumbungOS.md Bagian 3.6.
    $palettes = [
        'dark-text' => ['mark' => '#0F3D3E', 'gold' => '#E0A526', 'word' => '#0F3D3E', 'os' => '#A8690F'],
        'light-text' => ['mark' => '#F5F7F6', 'gold' => '#E0A526', 'word' => '#F5F7F6', 'os' => '#E0A526'],
        'mono' => ['mark' => '#141414', 'gold' => '#FFFFFF', 'word' => '#141414', 'os' => '#141414'],
    ];

    // Tinggi mark / ukuran teks / jarak (px).
    $sizes = [
        'sm' => ['mark' => 34, 'text' => 22, 'gap' => 10],
        'md' => ['mark' => 48, 'text' => 30, 'gap' => 12],
        'lg' => ['mark' => 96, 'text' => 64, 'gap' => 14],
    ];

    $palette = $palettes[$variant] ?? $palettes['dark-text'];
    $dimension = $sizes[$size] ?? $sizes['md'];
    $isMono = $variant === 'mono';
@endphp

<span
    {{ $attributes->merge(['class' => "lumbungos-brand-logo lumbungos-brand-logo--{$variant} lumbungos-brand-logo--{$size}"]) }}
    style="display: inline-flex; align-items: center; gap: {{ $dimension['gap'] }}px; line-height: 1;"
    data-variant="{{ $variant }}"
    data-size="{{ $size }}"
>
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 120 120"
        width="{{ $dimension['mark'] }}"
        height="{{ $dimension['mark'] }}"
        aria-hidden="true"
        focusable="false"
        style="flex-shrink: 0;"
    >
        <path d="M16 62 C24 34 42 14 60 9 C78 14 96 34 104 62 Z" fill="{{ $palette['mark'] }}"/>
        <circle cx="60" cy="42" r="7" fill="{{ $palette['gold'] }}"/>
        <rect x="30" y="70" width="16" height="16" rx="3" fill="{{ $palette['mark'] }}"/>
        <rect x="52" y="70" width="16" height="16" rx="3" fill="{{ $palette['mark'] }}"/>
        @if ($isMono)
            <rect x="75.5" y="71.5" width="13" height="13" rx="2" fill="#FFFFFF" stroke="#141414" stroke-width="3"/>
        @else
            <rect x="74" y="70" width="16" height="16" rx="3" fill="{{ $palette['gold'] }}"/>
        @endif
        <rect x="30" y="92" width="16" height="16" rx="3" fill="{{ $palette['mark'] }}"/>
        <rect x="52" y="92" width="16" height="16" rx="3" fill="{{ $palette['mark'] }}"/>
        <rect x="74" y="92" width="16" height="16" rx="3" fill="{{ $palette['mark'] }}"/>
    </svg>
    <span
        style="font-family: 'Space Grotesk', system-ui, sans-serif; font-weight: 700; font-size: {{ $dimension['text'] }}px; letter-spacing: -0.02em; color: {{ $palette['word'] }}; white-space: nowrap;"
    >Lumbung<span style="color: {{ $palette['os'] }};">OS</span></span>
</span>
