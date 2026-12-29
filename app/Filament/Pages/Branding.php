<?php

namespace App\Filament\Pages;

use App\Services\Branding\LogoService;
use BackedEnum;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * @property-read Schema $form
 */
class Branding extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected static string|UnitEnum|null $navigationGroup = 'Platform';

    protected static ?string $navigationLabel = 'Branding';

    protected static ?int $navigationSort = 4;

    protected string $view = 'filament.pages.branding';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.view') ?? false;
    }

    public function mount(): void
    {
        $this->form->fill([
            'logo' => app(LogoService::class)->customPath(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                FileUpload::make('logo')
                    ->label('Site logo')
                    ->image()
                    ->acceptedFileTypes([
                        'image/png',
                        'image/jpeg',
                        'image/webp',
                        'image/svg+xml',
                    ])
                    ->disk('public')
                    ->directory(LogoService::DIRECTORY)
                    ->visibility('public')
                    ->maxSize(2048)
                    ->helperText('PNG, JPG, WebP or SVG. Up to 2 MB. The logo shows in the sidebar, landing page, auth pages and browser tab.'),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        abort_unless(auth()->user()?->can('settings.update') ?? false, 403);

        $logoService = app(LogoService::class);
        $state = $this->form->getState();
        $path = $state['logo'] ?? null;

        $logoService->save(is_string($path) ? $path : null, auth()->id());
        $this->form->fill(['logo' => $logoService->customPath()]);

        Notification::make()
            ->title('Logo saved')
            ->success()
            ->send();
    }

    public function removeLogo(): void
    {
        abort_unless(auth()->user()?->can('settings.update') ?? false, 403);

        $logoService = app(LogoService::class);
        $logoService->remove(auth()->id());
        $this->form->fill(['logo' => null]);

        Notification::make()
            ->title('Logo removed')
            ->success()
            ->send();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $logoService = app(LogoService::class);

        return [
            'logoUrl' => $logoService->url(),
            'hasCustomLogo' => $logoService->hasCustomLogo(),
            'defaultLogoUrl' => asset(LogoService::DEFAULT_ASSET),
        ];
    }
}
