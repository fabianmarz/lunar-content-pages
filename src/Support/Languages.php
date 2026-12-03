<?php

namespace LunarContentPages\Support;

use Illuminate\Support\Collection;
use Lunar\Core\Models\Language;

/**
 * The languages page content can be translated into: Lunar's own language
 * records, with the default language first, as the panel's product form does.
 */
class Languages
{
    private const string DEFAULT_CODE_KEY = 'content-pages.default-language-code';

    /**
     * @return Collection<int, Language>
     */
    public static function all(): Collection
    {
        return Language::query()
            ->orderByDesc('default')
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'default']);
    }

    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return static::all()->pluck('code')->all() ?: [static::defaultCode()];
    }

    /**
     * Resolved once per request (scoped binding): table rows call it per cell.
     */
    public static function defaultCode(): string
    {
        if (! app()->bound(self::DEFAULT_CODE_KEY)) {
            app()->scoped(self::DEFAULT_CODE_KEY, fn (): string => Language::query()->where('default', true)->value('code') ?? app()->getLocale());
        }

        return app(self::DEFAULT_CODE_KEY);
    }

    /**
     * Clears the per-request default code, so the next call reads the table again.
     * Needed after a language change inside the same request.
     */
    public static function forget(): void
    {
        app()->forgetInstance(self::DEFAULT_CODE_KEY);
    }
}
