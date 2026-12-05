<?php

declare(strict_types=1);

namespace App\Filament\Pages\Tenancy;

use App\Domain\Tenancy\Actions\CreateCompanyAction;
use App\Models\User;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Tenancy\RegisterTenant;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

/**
 * Mendaftarkan perusahaan tambahan untuk user yang sudah punya akun.
 */
class RegisterCompany extends RegisterTenant
{
    protected static ?string $slug = 'perusahaan-baru';

    public static function getLabel(): string
    {
        return __('app.company.register');
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label(__('app.company.fields.name'))
                    ->placeholder(__('app.auth.register.company_name_placeholder'))
                    ->required()
                    ->maxLength(150),
                TextInput::make('npwp')
                    ->label(__('app.company.fields.npwp'))
                    ->maxLength(32),
            ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRegistration(array $data): Model
    {
        /** @var User $user */
        $user = auth()->user();

        return app(CreateCompanyAction::class)->execute($user, [
            'name' => $data['name'],
            'npwp' => $data['npwp'] ?? null,
        ]);
    }
}
