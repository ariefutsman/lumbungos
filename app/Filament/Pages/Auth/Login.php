<?php

declare(strict_types=1);

namespace App\Filament\Pages\Auth;

use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

/**
 * Halaman masuk sesuai DESIGN Bagian 5. Logika autentikasi (rate limit 5/menit, 2FA) tetap dari Filament.
 */
class Login extends BaseLogin
{
    protected static string $layout = 'filament.layouts.auth';

    protected string $view = 'filament.pages.auth.auth-page';

    public function getTitle(): string|Htmlable
    {
        return __('app.auth.login.title');
    }

    public function getHeading(): string|Htmlable|null
    {
        if (filled($this->userUndertakingMultiFactorAuthentication)) {
            return parent::getHeading();
        }

        return __('app.auth.login.heading');
    }

    public function getSubheading(): string|Htmlable|null
    {
        if (filled($this->userUndertakingMultiFactorAuthentication)) {
            return parent::getSubheading();
        }

        return __('app.auth.login.subheading');
    }

    /**
     * @return array{text: string, label: string, url: string}|null
     */
    public function getFooterLink(): ?array
    {
        if (filled($this->userUndertakingMultiFactorAuthentication) || ! filament()->hasRegistration()) {
            return null;
        }

        return [
            'text' => __('app.auth.login.no_account'),
            'label' => __('app.auth.login.register_link'),
            'url' => filament()->getRegistrationUrl(),
        ];
    }

    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('email')
            ->label(__('filament-panels::auth/pages/login.form.email.label'))
            ->placeholder(__('app.auth.login.email_placeholder'))
            ->email()
            ->required()
            ->autocomplete()
            ->autofocus();
    }

    protected function getPasswordFormComponent(): Component
    {
        $hint = filament()->hasPasswordReset()
            ? new HtmlString('<a href="'.e(filament()->getRequestPasswordResetUrl()).'" class="lumbung-auth-link" tabindex="-1">'.e(__('app.auth.login.forgot_password')).'</a>')
            : null;

        return TextInput::make('password')
            ->label(__('filament-panels::auth/pages/login.form.password.label'))
            ->placeholder(__('app.auth.login.password_placeholder'))
            ->hint($hint)
            ->password()
            ->revealable(filament()->arePasswordsRevealable())
            ->autocomplete('current-password')
            ->required();
    }

    protected function getRememberFormComponent(): Component
    {
        return Checkbox::make('remember')
            ->label(__('app.auth.login.remember'));
    }
}
