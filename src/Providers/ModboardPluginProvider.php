<?php

namespace Kindaw\Modboard\Providers;

use App\Models\Subuser;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\ServiceProvider;
use Kindaw\Modboard\Filament\Support\UiSettings;
use Kindaw\Modboard\Services\ChangePlanner;
use Kindaw\Modboard\Services\CsvExporter;
use Kindaw\Modboard\Services\CsvImporter;
use Kindaw\Modboard\Services\DependencyPlanner;
use Kindaw\Modboard\Services\GitHubPusher;
use Kindaw\Modboard\Services\Identifier;
use Kindaw\Modboard\Services\JarInspector;
use Kindaw\Modboard\Services\ModService;
use Kindaw\Modboard\Services\PackwizExporter;
use Kindaw\Modboard\Services\PluginSettings;
use Kindaw\Modboard\Services\Providers\CurseForgeProvider;
use Kindaw\Modboard\Services\Providers\ModrinthProvider;
use Kindaw\Modboard\Services\Providers\ProviderRegistry;
use Kindaw\Modboard\Services\Snapshots;

/**
 * Pelican loads every class in src/Providers/ (docs/spike.md, item 1). Config, lang, views and
 * migrations are loaded by Pelican too, under the plugin id "modboard".
 */
class ModboardPluginProvider extends ServiceProvider
{
    /** Services that hold no request state; one instance per app. */
    public const SINGLETONS = [
        PluginSettings::class,
        ModrinthProvider::class,
        CurseForgeProvider::class,
        ProviderRegistry::class,
        JarInspector::class,
        Identifier::class,
        DependencyPlanner::class,
        Snapshots::class,
        ModService::class,
        ChangePlanner::class,
        CsvExporter::class,
        CsvImporter::class,
        PackwizExporter::class,
        GitHubPusher::class,
    ];

    public function register(): void
    {
        foreach (self::SINGLETONS as $class) {
            $this->app->singleton($class);
        }
        $this->registerPermissions();
    }

    /**
     * Activity events Modboard writes (ActivityLogger) and the lang key under modboard::activity for each.
     * The panel reads activity.<event with ":" as ".">.
     */
    public const ACTIVITY_EVENTS = [
        'server:modboard.apply' => 'apply',
        'server:modboard.force-apply' => 'force-apply',
    ];

    /**
     * Runs in the queue worker too, which never loads the panel plugin (ModboardPlugin::boot), so the admin's
     * countdown and CSV limit must be copied over the config here for ForceApplyJob and CsvImporter to see them.
     */
    public function boot(): void
    {
        UiSettings::applyToConfig();
        $this->registerActivityLines();
        $this->loadRoutesFrom(plugin_path('modboard', 'routes/web.php'));
    }

    /** Put the texts of Modboard's activity events into the panel's own "activity" lang group. */
    protected function registerActivityLines(): void
    {
        $translator = app('translator');
        foreach (array_unique(['en', (string) app()->getLocale()]) as $locale) {
            $lines = [];
            foreach (self::ACTIVITY_EVENTS as $event => $key) {
                $text = Lang::get('modboard::activity.'.$key, [], $locale, false);
                if ($text !== 'modboard::activity.'.$key) {
                    $lines['activity.'.str_replace(':', '.', $event)] = $text;
                }
            }
            // addLines() marks the group as loaded; load the panel's own activity.php first so it is not lost.
            $translator->load('*', 'activity', $locale);
            $translator->addLines($lines, $locale);
        }
    }

    /** Subuser permissions mods.view / mods.manage / mods.apply (docs/design.md section 6). */
    protected function registerPermissions(): void
    {
        Subuser::registerCustomPermissions(
            name: 'mods',
            permissions: ['view', 'manage', 'apply', 'sync'],
            translationPrefix: 'modboard::permissions',
            icon: 'tabler-packages',
        );
    }
}
