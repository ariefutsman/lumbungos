<x-filament-panels::page>
    <form wire:submit="save" class="lumbung-form-page">
        {{ $this->form }}

        <div class="lumbung-form-actions">
            @foreach ($this->getFormActions() as $action)
                {{ $action }}
            @endforeach
        </div>
    </form>
</x-filament-panels::page>
