<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Fixed page heroes become ordinary leading hero blocks. Afterwards editors
     * can reorder, repeat, or remove them like every other flexible block.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('pages', 'hero')) {
            return;
        }

        DB::table('pages')->get(['id', 'blocks', 'hero'])->each(function (object $page): void {
            $heroes = json_decode($page->hero ?? '[]', true) ?: [];
            $blocks = json_decode($page->blocks ?? '[]', true) ?: [];

            if (! is_array($heroes) || ! is_array($blocks)) {
                return;
            }

            $changed = false;

            foreach ($heroes as $locale => $hero) {
                if (! is_array($hero) || ! $this->meaningful($hero)) {
                    continue;
                }

                $list = $blocks[$locale] ?? [];
                $list = is_array($list) ? $list : [];

                $first = $list[0] ?? null;

                if (($first['type'] ?? null) !== 'hero' || ($first['data'] ?? null) !== $hero) {
                    array_unshift($list, [
                        'id' => (string) Str::uuid(),
                        'type' => 'hero',
                        'enabled' => true,
                        'data' => $hero,
                    ]);
                }

                $blocks[$locale] = $list;
                $changed = true;
            }

            if ($changed) {
                DB::table('pages')->where('id', $page->id)->update(['blocks' => json_encode($blocks)]);
            }
        });

        Schema::table('pages', function (Blueprint $table): void {
            $table->dropColumn('hero');
        });
    }

    /**
     * Rollback restores one hero payload per language from the first hero block.
     * Additional hero blocks remain blocks because the fixed schema cannot hold them.
     */
    public function down(): void
    {
        if (! Schema::hasColumn('pages', 'hero')) {
            Schema::table('pages', function (Blueprint $table): void {
                $table->json('hero')->nullable()->after('blocks');
            });
        }

        DB::table('pages')->get(['id', 'blocks'])->each(function (object $page): void {
            $blocks = json_decode($page->blocks ?? '[]', true) ?: [];

            if (! is_array($blocks)) {
                return;
            }

            $heroes = [];

            foreach ($blocks as $locale => $list) {
                foreach ((array) $list as $block) {
                    if (($block['type'] ?? null) === 'hero') {
                        $heroes[$locale] = $block['data'] ?? [];
                        break;
                    }
                }
            }

            DB::table('pages')->where('id', $page->id)->update(['hero' => json_encode($heroes)]);
        });
    }

    /**
     * @param  array<string, mixed>  $hero
     */
    private function meaningful(array $hero): bool
    {
        foreach (['image', 'headline', 'lead', 'page_image'] as $key) {
            $value = $hero[$key] ?? null;

            if (is_string($value) && trim(strip_tags($value)) !== '') {
                return true;
            }

            if (! is_string($value) && filled($value)) {
                return true;
            }
        }

        return false;
    }
};
