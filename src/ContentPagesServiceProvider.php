<?php

namespace LunarContentPages;

use Illuminate\Support\ServiceProvider;
use Lunar\Core\Models\Language;
use Lunar\Core\Models\Url;
use Lunar\Panel\Facades\Panel;
use Lunar\Panel\PanelManager;
use LunarContentPages\Console\RebuildPaths;
use LunarContentPages\Models\Page;
use LunarContentPages\Support\LanguagePathsObserver;
use LunarContentPages\Support\PageSlugSync;

class ContentPagesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__).'/config/content-pages.php', 'content-pages');
    }

    /**
     * Bootstrap the package: translations, migrations, panel section, and the
     * Vite module wiring that makes the panel emit this add-on's bundle.
     */
    public function boot(): void
    {
        // The namespace registered here is what ContentPagesSection::langNamespaces()
        // opts in to serving through the panel's translations endpoint.
        $this->loadTranslationsFrom(dirname(__DIR__).'/resources/lang', 'content-pages');
        $this->loadMigrationsFrom(dirname(__DIR__).'/database/migrations');

        // Adding, re-coding or deleting a language changes every page's `paths`.
        Language::observe(LanguagePathsObserver::class);

        // Page slugs live in Lunar's `urls` table: any change to one of a page's rows refreshes
        // the page's slug cache (and with it `paths`).
        $syncPage = function (Url $url): void {
            if ($url->element_type === (new Page)->getMorphClass()) {
                if ($page = Page::query()->find($url->element_id)) {
                    PageSlugSync::pull($page);
                }
            }
        };
        Url::saved($syncPage);
        Url::deleted($syncPage);

        if ($this->app->runningInConsole()) {
            $this->commands([RebuildPaths::class]);
        }

        if (! config('content-pages.enabled', true)) {
            return;
        }

        // Registration must land during boot — the panel processes sections
        // once at app booted and silently ignores anything later.
        Panel::section(new ContentPagesSection);

        $this->app->make(PanelManager::class)->vite('content-pages', [
            'input' => 'resources/js/addon.ts',
            'hotFile' => null,
            'buildDirectory' => 'vendor/lunar-panel/content-pages',
            // Lets `php artisan lunar:panel:link` symlink this package's
            // compiled build/ into public/vendor/lunar-panel/content-pages.
            '__buildSourcePath' => dirname(__DIR__).'/build',
        ]);
    }
}
