<x-filament-panels::page>
    <div class="lumbung-help">
        <nav class="lumbung-help-toc" aria-label="{{ __('help.title') }}">
            @foreach ($this->getSections() as $section)
                <a href="#{{ $section['key'] }}" class="lumbung-help-toc-link">{{ $section['title'] }}</a>
            @endforeach
        </nav>

        <div class="lumbung-help-sections">
            @foreach ($this->getSections() as $section)
                <section id="{{ $section['key'] }}" class="lumbung-help-section">
                    <h2 class="lumbung-help-title">{{ $section['title'] }}</h2>

                    @if (filled($section['intro']))
                        <p class="lumbung-help-intro">{{ $section['intro'] }}</p>
                    @endif

                    <ol class="lumbung-help-steps">
                        @foreach ($section['steps'] as $step)
                            <li>{{ $step }}</li>
                        @endforeach
                    </ol>

                    @if ($section['links'] !== [])
                        <p class="lumbung-help-links">
                            <span>{{ __('help.related') }}</span>
                            @foreach ($section['links'] as $link)
                                <a href="{{ $link['url'] }}">{{ $link['label'] }}</a>
                            @endforeach
                        </p>
                    @endif
                </section>
            @endforeach

            <p class="lumbung-help-contact">{{ __('help.contact') }}</p>
        </div>
    </div>
</x-filament-panels::page>
