<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Lunar\Core\Models\Language;
use Lunar\Core\Models\Url;
use LunarContentPages\Models\Page;

/**
 * Page slugs move into Lunar's `urls` table, like product slugs. The `slug` column stays as a
 * per-language cache of the url rows, so only the rows are created here.
 */
return new class extends Migration
{
    public function up(): void
    {
        $languageIds = Language::query()->pluck('id', 'code');

        if ($languageIds->isEmpty() || DB::table('pages')->doesntExist()) {
            return;
        }

        $morphClass = (new Page)->getMorphClass();
        $defaultCode = Language::query()->where('default', true)->value('code');

        Url::withoutEvents(function () use ($languageIds, $morphClass, $defaultCode): void {
            foreach (DB::table('pages')->orderBy('id')->get(['id', 'slug']) as $row) {
                if (Url::query()->where('element_type', $morphClass)->where('element_id', $row->id)->exists()) {
                    continue;
                }

                $slugs = array_filter((array) json_decode((string) $row->slug, true), 'filled');

                // The default language first: its row becomes the element's default url.
                uksort($slugs, fn (string $a, string $b): int => ($b === $defaultCode) <=> ($a === $defaultCode));

                $first = true;

                foreach ($slugs as $code => $slug) {
                    if (! isset($languageIds[$code])) {
                        continue;
                    }

                    Url::query()->create([
                        'element_type' => $morphClass,
                        'element_id' => $row->id,
                        'language_id' => $languageIds[$code],
                        'slug' => $slug,
                        'default' => $first,
                    ]);

                    $first = false;
                }
            }
        });
    }

    public function down(): void
    {
        DB::table((new Url)->getTable())->where('element_type', (new Page)->getMorphClass())->delete();
    }
};
