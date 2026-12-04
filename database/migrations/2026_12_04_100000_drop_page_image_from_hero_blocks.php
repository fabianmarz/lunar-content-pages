<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * `page_image` was residue of the Statamic import schema: a page-level
     * visual folded into hero block data, never rendered anywhere. The hero
     * block no longer declares the field, so the key leaves the stored data.
     */
    public function up(): void
    {
        DB::table('pages')->get(['id', 'blocks'])->each(function (object $page): void {
            $blocks = json_decode($page->blocks ?? '[]', true) ?: [];

            if (! is_array($blocks)) {
                return;
            }

            $changed = false;

            foreach ($blocks as $locale => $list) {
                foreach ((array) $list as $index => $block) {
                    if (($block['type'] ?? null) === 'hero' && array_key_exists('page_image', (array) ($block['data'] ?? []))) {
                        unset($blocks[$locale][$index]['data']['page_image']);
                        $changed = true;
                    }
                }
            }

            if ($changed) {
                DB::table('pages')->where('id', $page->id)->update(['blocks' => json_encode($blocks)]);
            }
        });
    }

    public function down(): void
    {
        // The removed values are unrecoverable and were never rendered.
    }
};
