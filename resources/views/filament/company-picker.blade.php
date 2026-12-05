<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('app.company_picker.title') }} · LumbungOS</title>
    <link rel="icon" href="{{ asset('images/brand/favicon.svg') }}" type="image/svg+xml">
    @vite('resources/css/filament/app/theme.css')
</head>
<body class="lumbung-picker-body">
    <main class="lumbung-picker">
        <header class="lumbung-picker-header">
            <x-brand-logo variant="dark-text" size="sm" />
            <h1 class="lumbung-auth-title">{{ __('app.company_picker.heading') }}</h1>
            <p class="lumbung-auth-subtitle">{{ __('app.company_picker.subheading') }}</p>
        </header>

        <ul class="lumbung-picker-list">
            @foreach ($companies as $company)
                <li>
                    <a href="{{ $company['url'] }}" class="lumbung-picker-card">
                        <span class="lumbung-picker-avatar" aria-hidden="true">{{ $company['initials'] }}</span>
                        <span class="lumbung-picker-text">
                            <span class="lumbung-picker-name">{{ $company['name'] }}</span>
                            <span class="lumbung-picker-meta">
                                {{ $company['role'] }}
                                @unless ($company['is_active'])
                                    · <span class="lumbung-picker-suspended">{{ __('app.company_picker.suspended') }}</span>
                                @endunless
                            </span>
                        </span>
                        <span class="lumbung-picker-open">{{ __('app.company_picker.open') }}</span>
                    </a>
                </li>
            @endforeach
        </ul>

        <footer class="lumbung-picker-footer">
            @if ($registerUrl)
                <a href="{{ $registerUrl }}" class="lumbung-auth-link">{{ __('app.company_picker.create') }}</a>
            @endif

            <form method="POST" action="{{ $logoutUrl }}">
                @csrf
                <button type="submit" class="lumbung-picker-logout">{{ __('app.company_picker.logout') }}</button>
            </form>
        </footer>
    </main>
</body>
</html>
