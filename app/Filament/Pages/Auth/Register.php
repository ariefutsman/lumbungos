<?php

declare(strict_types=1);

namespace App\Filament\Pages\Auth;

use App\Domain\Tenancy\Actions\RegisterCompanyAction;
use App\Support\Throttle\ActionThrottle;
use Filament\Actions\Action;
use Filament\Auth\Http\Responses\Contracts\RegistrationResponse;
use Filament\Auth\Pages\Register as BaseRegister;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Exposed;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\RateLimiter;
use SensitiveParameter;

/**
 * "Daftarkan usaha Anda" (PRD 4): membuat user + perusahaan + onboarding + masa uji coba sekaligus.
 */
class Register extends BaseRegister
{
    protected static string $layout = 'filament.layouts.auth';

    protected string $view = 'filament.pages.auth.auth-page';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('company_name')
                    ->label(__('app.auth.register.company_name'))
                    ->placeholder(__('app.auth.register.company_name_placeholder'))
                    ->required()
                    ->maxLength(150)
                    ->autofocus(),
                $this->getNameFormComponent()
                    ->label(__('app.auth.register.name'))
                    ->autofocus(false),
                $this->getEmailFormComponent()
                    ->placeholder(__('app.auth.login.email_placeholder')),
                $this->getPasswordFormComponent()
                    ->placeholder(__('app.auth.login.password_placeholder')),
                $this->getPasswordConfirmationFormComponent(),
            ]);
    }

    public function getTitle(): string|Htmlable
    {
        return __('app.auth.register.title');
    }

    public function getHeading(): string|Htmlable|null
    {
        return __('app.auth.register.heading');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return __('app.auth.register.subheading');
    }

    /**
     * @return array{text: string, label: string, url: string}
     */
    public function getFooterLink(): array
    {
        return [
            'text' => __('app.auth.register.has_account'),
            'label' => __('app.auth.register.login_link'),
            'url' => filament()->getLoginUrl(),
        ];
    }

    public function getRegisterFormAction(): Action
    {
        return parent::getRegisterFormAction()->label(__('app.auth.register.submit'));
    }

    /**
     * Selain batas bawaan Filament (per menit), pendaftaran perusahaan yang berhasil dibatasi per IP per jam (PRD 16).
     */
    #[Exposed]
    public function register(): ?RegistrationResponse
    {
        $key = ActionThrottle::key('registrations', (string) request()->ip());
        [$max] = ActionThrottle::limits('registrations');

        if (RateLimiter::tooManyAttempts($key, $max)) {
            Notification::make()
                ->danger()
                ->title(__('app.errors.too_many_registrations', ['minutes' => (int) ceil(RateLimiter::availableIn($key) / 60)]))
                ->send();

            return null;
        }

        return parent::register();
    }

    protected function afterRegister(): void
    {
        [, $decay] = ActionThrottle::limits('registrations');

        RateLimiter::hit(ActionThrottle::key('registrations', (string) request()->ip()), $decay);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRegistration(#[SensitiveParameter] array $data): Model
    {
        return app(RegisterCompanyAction::class)->execute([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'company_name' => $data['company_name'],
        ]);
    }
}
