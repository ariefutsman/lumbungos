{{-- Konten halaman masuk/registrasi: judul, subjudul, form, dan tautan bawah. --}}
<div class="lumbung-auth-page">
    <header class="lumbung-auth-header">
        <h1 class="lumbung-auth-title">{{ $this->getHeading() }}</h1>

        @if (filled($subheading = $this->getSubheading()))
            <p class="lumbung-auth-subtitle">{{ $subheading }}</p>
        @endif
    </header>

    {{ $this->content }}

    @if (method_exists($this, 'getFooterLink') && filled($footer = $this->getFooterLink()))
        <p class="lumbung-auth-switch">
            {{ $footer['text'] }}
            <a href="{{ $footer['url'] }}" class="lumbung-auth-link">{{ $footer['label'] }}</a>
        </p>
    @endif

    <x-filament-actions::modals />
</div>
