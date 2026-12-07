<?php

declare(strict_types=1);

namespace App\Filament\Pages\Settings;

use App\Domain\Import\Actions\UploadImportAction;
use App\Domain\Import\Enums\ImportType;
use App\Domain\Import\Services\ImportAuthorization;
use App\Domain\Import\Services\TemplateExporter;
use App\Domain\Period\Services\PeriodService;
use App\Domain\Tenancy\Services\CurrentCompany;
use App\Filament\Concerns\HandlesDomainExceptions;
use App\Filament\Resources\ImportBatches\ImportBatchResource;
use App\Models\User;
use App\Support\Throttle\ActionThrottle;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Page;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Illuminate\Support\HtmlString;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Impor data dari Excel (PRD 10.1): pilih jenis → unduh template → unggah → pratinjau di Riwayat Impor → proses.
 *
 * @property-read Schema $form
 */
class ImportData extends Page
{
    use HandlesDomainExceptions;

    protected static ?string $slug = 'impor-data';

    protected static ?int $navigationSort = 80;

    protected string $view = 'filament.pages.form-page';

    /** @var array<string, mixed> */
    public array $data = [];

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        return $user !== null && ImportAuthorization::options($user) !== [];
    }

    public static function getNavigationGroup(): ?string
    {
        return __('app.navigation.settings');
    }

    public static function getNavigationLabel(): string
    {
        return __('import.page.title');
    }

    public function getTitle(): string
    {
        return __('import.page.title');
    }

    public function getSubheading(): ?string
    {
        return __('import.page.subheading');
    }

    public function mount(): void
    {
        $type = request()->query('jenis');

        $this->form->fill([
            'type' => is_string($type) && array_key_exists($type, $this->typeOptions()) ? $type : array_key_first($this->typeOptions()),
            'date' => app(PeriodService::class)->today()->startOfMonth()->subDay()->toDateString(),
            'post' => false,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make(__('import.page.step_type'))
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        Select::make('type')
                            ->label(__('import.fields.type'))
                            ->options(fn (): array => $this->typeOptions())
                            ->required()
                            ->live()
                            ->native(false),
                        Html::make(fn (Get $get): HtmlString => $this->typeNotes($get('type'))),
                        DatePicker::make('date')
                            ->label(__('import.fields.date'))
                            ->helperText(__('import.fields.date_help'))
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->required()
                            ->visible(fn (Get $get): bool => in_array($get('type'), [ImportType::OpeningBalances->value, ImportType::OpeningStock->value], true)),
                        Toggle::make('post')
                            ->label(__('import.fields.post'))
                            ->helperText(__('import.fields.post_help'))
                            ->visible(fn (Get $get): bool => $get('type') === ImportType::Journals->value),
                    ]),
                Section::make(__('import.page.step_file'))
                    ->description(__('import.page.step_file_help', ['max' => number_format((int) config('import.max_rows'), 0, ',', '.')]))
                    ->columnSpanFull()
                    ->schema([
                        FileUpload::make('file')
                            ->label(__('import.fields.file'))
                            ->disk(config('import.disk'))
                            ->directory(fn (): string => 'imports/'.app(CurrentCompany::class)->id())
                            ->visibility('private')
                            ->storeFileNamesIn('file_name')
                            ->helperText(__('import.page.file_types'))
                            ->maxSize((int) config('import.max_file_kb'))
                            ->required(),
                    ]),
            ]);
    }

    public function save(): void
    {
        $state = $this->form->getState();

        try {
            $batch = $this->runDomainAction(function () use ($state) {
                ActionThrottle::hit('imports', $this->user()->id);

                return app(UploadImportAction::class)->execute(
                    $this->user(),
                    ImportType::from((string) $state['type']),
                    (string) $state['file'],
                    (string) ($state['file_name'] ?? basename((string) $state['file'])),
                    ['date' => $state['date'] ?? null, 'post' => (bool) ($state['post'] ?? false)],
                );
            });
        } catch (Halt) {
            return;
        }

        $this->redirect(ImportBatchResource::getUrl('view', ['record' => $batch]));
    }

    /**
     * @return list<Action>
     */
    public function getFormActions(): array
    {
        return [
            Action::make('save')
                ->label(__('import.actions.check'))
                ->submit('save'),
            $this->templateAction(),
        ];
    }

    public function templateAction(): Action
    {
        return Action::make('template')
            ->label(__('import.actions.template'))
            ->color('gray')
            ->icon('heroicon-o-arrow-down-tray')
            ->action(fn (): ?BinaryFileResponse => $this->downloadTemplate());
    }

    public function downloadTemplate(): ?BinaryFileResponse
    {
        $type = ImportType::tryFrom((string) ($this->data['type'] ?? ''));

        if ($type === null || ! ImportAuthorization::allows($this->user(), $type)) {
            return null;
        }

        return response()
            ->download(app(TemplateExporter::class)->export($type), TemplateExporter::fileName($type))
            ->deleteFileAfterSend();
    }

    /**
     * @return array<string, string>
     */
    private function typeOptions(): array
    {
        return ImportAuthorization::options($this->user());
    }

    private function typeNotes(mixed $type): HtmlString
    {
        $type = ImportType::tryFrom((string) $type);

        if ($type === null) {
            return new HtmlString('');
        }

        $notes = array_map(fn (string $note): string => '<li>'.e($note).'</li>', (array) __('import.template.type_notes.'.$type->value));

        return new HtmlString('<ul class="lumbung-note">'.implode('', $notes).'</ul>');
    }

    private function user(): User
    {
        /** @var User */
        return auth()->user();
    }
}
