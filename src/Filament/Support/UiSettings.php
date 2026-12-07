<?php

namespace Kindaw\Modboard\Filament\Support;

use Kindaw\Modboard\Models\Setting;

/**
 * The plugin-wide settings an admin can change (Admin > Plugins > Settings), kept in mm_settings.
 * The CurseForge key is NOT here: it goes only through Services\PluginSettings.
 * Defaults come from config/modboard.php.
 */
class UiSettings
{
    public const BROWSE_STYLES = ['modrinth', 'cards'];

    public const COUNTDOWN = 'countdown_seconds';

    public const CSV_ROWS = 'csv_max_rows';

    public const BROWSE_STYLE = 'browse_style';

    public const SHOW_ON_QUALIFYING = 'show_on_qualifying';

    public static function countdown(): int
    {
        return max(0, min(600, (int) self::get(self::COUNTDOWN, (int) config('modboard.countdown_seconds', 60))));
    }

    public static function csvMaxRows(): int
    {
        return max(1, min(5000, (int) self::get(self::CSV_ROWS, (int) config('modboard.csv.max_rows', 500))));
    }

    public static function browseStyle(): string
    {
        $v = (string) self::get(self::BROWSE_STYLE, 'cards');

        return in_array($v, self::BROWSE_STYLES, true) ? $v : 'cards';
    }

    public static function showOnQualifying(): bool
    {
        return (bool) self::get(self::SHOW_ON_QUALIFYING, true);
    }

    /** @param array{countdown?: mixed, csv_rows?: mixed, browse_style?: mixed, show_on_qualifying?: mixed} $data */
    public static function save(array $data): void
    {
        if (isset($data['countdown'])) {
            self::put(self::COUNTDOWN, max(0, min(600, (int) $data['countdown'])));
        }
        if (isset($data['csv_rows'])) {
            self::put(self::CSV_ROWS, max(1, min(5000, (int) $data['csv_rows'])));
        }
        if (isset($data['browse_style']) && in_array($data['browse_style'], self::BROWSE_STYLES, true)) {
            self::put(self::BROWSE_STYLE, $data['browse_style']);
        }
        if (array_key_exists('show_on_qualifying', $data)) {
            self::put(self::SHOW_ON_QUALIFYING, $data['show_on_qualifying'] ? true : false);
        }
    }

    /**
     * Copy the saved values over config('modboard.*'), so the core services (CsvImporter reads
     * modboard.csv.max_rows, the apply jobs read modboard.countdown_seconds) see what the admin chose.
     * Safe to call before the tables exist.
     */
    public static function applyToConfig(): void
    {
        try {
            config([
                'modboard.countdown_seconds' => self::countdown(),
                'modboard.csv.max_rows' => self::csvMaxRows(),
            ]);
        } catch (\Throwable) {
            // mm_settings missing (before p:plugin:install): keep the config defaults.
        }
    }

    private static function get(string $key, mixed $default): mixed
    {
        try {
            $raw = Setting::query()->find($key)?->value;
        } catch (\Throwable) {
            return $default; // table missing or APP_KEY changed: never take the panel down for a setting
        }
        if ($raw === null) {
            return $default;
        }
        $decoded = json_decode((string) $raw, true);

        return json_last_error() === JSON_ERROR_NONE ? $decoded : $default;
    }

    private static function put(string $key, mixed $value): void
    {
        Setting::query()->updateOrCreate(['key' => $key], ['value' => json_encode($value)]);
    }
}
