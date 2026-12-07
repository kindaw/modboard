<?php

namespace Kindaw\Modboard\Services;

use Kindaw\Modboard\Models\Setting;

/**
 * Plugin-wide settings stored encrypted in mm_settings. The CurseForge key is read only here
 * and only handed to CurseForgeProvider; it is never logged or sent to the browser.
 * Not cached, so a long-running queue worker sees a changed key at once.
 */
class PluginSettings
{
    public const CURSEFORGE_KEY = 'curseforge_api_key';

    public function curseForgeKey(): ?string
    {
        $value = Setting::query()->find(self::CURSEFORGE_KEY)?->value;

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    public function hasCurseForgeKey(): bool
    {
        return $this->curseForgeKey() !== null;
    }

    /** Save, or clear with null or "". */
    public function setCurseForgeKey(?string $key): void
    {
        $key = trim((string) $key);
        if ($key === '') {
            Setting::query()->whereKey(self::CURSEFORGE_KEY)->delete();

            return;
        }
        Setting::query()->updateOrCreate(['key' => self::CURSEFORGE_KEY], ['value' => $key]);
    }
}
