<x-filament-panels::page>
    <div class="lumbung-report-filters">
        {{ $this->form }}
    </div>

    @include('filament.reports.document', ['document' => $document])
</x-filament-panels::page>
