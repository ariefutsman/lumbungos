@if (app(\App\Domain\Tenancy\Services\CurrentCompany::class)->isReadOnly())
    <div class="lumbung-read-only-banner" role="status">
        {{ __('app.read_only.banner') }}
    </div>
@endif
