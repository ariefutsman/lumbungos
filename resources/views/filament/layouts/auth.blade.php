{{--
    Tata letak halaman masuk & registrasi (DESIGN Bagian 5.1):
    panel kiri hijau (lockup, headline, poin keunggulan), panel kanan form.
--}}
<x-filament-panels::layout.base :livewire="$livewire">
    <div class="lumbung-auth">
        <aside class="lumbung-auth-brand">
            <div class="lumbung-auth-brand-top">
                <x-brand-logo variant="light-text" size="md" />
            </div>

            <div class="lumbung-auth-brand-body">
                <h2 class="lumbung-auth-headline">{{ __('app.tagline') }}</h2>

                <ul class="lumbung-auth-points">
                    @foreach (__('app.auth.brand_points') as $point)
                        <li>
                            <span class="lumbung-auth-point-marker" aria-hidden="true"></span>
                            <span>{{ $point }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>

            <p class="lumbung-auth-footer">&copy; {{ now()->year }} LumbungOS</p>
        </aside>

        <main id="fi-main-content" class="lumbung-auth-main">
            <div class="lumbung-auth-form">
                {{ $slot }}
            </div>
        </main>
    </div>
</x-filament-panels::layout.base>
