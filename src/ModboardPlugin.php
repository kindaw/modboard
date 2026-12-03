<?php

namespace Kindaw\Modboard;

use App\Contracts\Plugins\HasPluginSettings;
use Filament\Contracts\Plugin;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Panel;
use Kindaw\Modboard\Filament\Support\UiSettings;
use Kindaw\Modboard\Services\PluginSettings;

/**
 * Registers the pages (Pelican does not discover plugin pages by itself, docs/spike.md item 1) and the
 * Admin > Plugins > Settings form. The CurseForge key is saved only through PluginSettings::setCurseForgeKey()
 * and is never filled back into the form.
 */
class ModboardPlugin implements HasPluginSettings, Plugin
{
    public function getId(): string
    {
        return 'modboard';
    }

    public function register(Panel $panel): void
    {
        $id = str($panel->getId())->title();
        $dir = plugin_path($this->getId(), "src/Filament/$id/Pages");
        if (is_dir($dir)) {
            $panel->discoverPages($dir, "Kindaw\\Modboard\\Filament\\$id\\Pages");
        }
    }

    public function boot(Panel $panel): void
    {
        UiSettings::applyToConfig();
    }

    /** What the form starts with. No key here, ever. */
    public function getSettingsFormData(): array
    {
        return [
            'curseforge_key' => null,
            'clear_curseforge_key' => false,
            'countdown' => UiSettings::countdown(),
            'csv_rows' => UiSettings::csvMaxRows(),
            'browse_style' => UiSettings::browseStyle(),
            'show_on_qualifying' => UiSettings::showOnQualifying(),
        ];
    }

    /** @return array<int, \Filament\Forms\Components\Field> */
    public function getSettingsForm(): array
    {
        $hasKey = app(PluginSettings::class)->hasCurseForgeKey();

        return [
            TextInput::make('curseforge_key')
                ->label(__('modboard::ui.admin.api_key').' ('.($hasKey ? __('modboard::ui.admin.key_set') : __('modboard::ui.admin.key_unset')).')')
                ->password()
                ->revealable()
                ->autocomplete('off')
                ->maxLength(200)
                ->helperText(__('modboard::ui.admin.key_help')),
            Toggle::make('clear_curseforge_key')
                ->label(__('modboard::ui.admin.key_clear'))
                ->visible($hasKey),
            TextInput::make('countdown')
                ->label(__('modboard::ui.admin.countdown'))
                ->numeric()->minValue(0)->maxValue(600)->required(),
            TextInput::make('csv_rows')
                ->label(__('modboard::ui.admin.csv_rows'))
                ->numeric()->minValue(1)->maxValue(5000)->required(),
            Radio::make('browse_style')
                ->label(__('modboard::ui.admin.browse_style'))
                ->options([
                    'cards' => __('modboard::ui.admin.style_cards'),
                    'modrinth' => __('modboard::ui.admin.style_modrinth'),
                ])->required(),
            Toggle::make('show_on_qualifying')
                ->label(__('modboard::ui.admin.show_on_qualifying'))
                ->helperText(__('modboard::ui.admin.show_on_qualifying_help')),
        ];
    }

    public function saveSettings(array $data): void
    {
        $settings = app(PluginSettings::class);
        if (! empty($data['clear_curseforge_key'])) {
            $settings->setCurseForgeKey(null);
        } elseif (isset($data['curseforge_key']) && trim((string) $data['curseforge_key']) !== '') {
            $settings->setCurseForgeKey((string) $data['curseforge_key']);
        }
        UiSettings::save([
            'countdown' => $data['countdown'] ?? null,
            'csv_rows' => $data['csv_rows'] ?? null,
            'browse_style' => $data['browse_style'] ?? null,
            'show_on_qualifying' => (bool) ($data['show_on_qualifying'] ?? false),
        ]);

        Notification::make()
            ->title(__('modboard::ui.admin.saved'))
            ->success()
            ->send();
    }
}
