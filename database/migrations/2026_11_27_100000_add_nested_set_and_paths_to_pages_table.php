<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Lunar\Nestedset\NestedSet;
use LunarContentPages\Models\Page;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            // `parent_id` already exists (with its foreign key), so only the
            // interval columns and the composite index NestedSet::columns() defines are added.
            $table->unsignedInteger(NestedSet::LFT)->default(0);
            $table->unsignedInteger(NestedSet::RGT)->default(0);
            $table->json('paths')->nullable()->after('slug');
            $table->index(NestedSet::getDefaultColumns());
        });

        // A fresh install has no pages and possibly no languages table content yet.
        if (DB::table('pages')->doesntExist()) {
            return;
        }

        // Siblings keep creation order: seed the intervals from `id` order, then let
        // fixTree() lay them out from parent_id.
        $position = 0;

        foreach (DB::table('pages')->orderBy('id')->pluck('id') as $id) {
            DB::table('pages')->where('id', $id)->update([NestedSet::LFT => ++$position]);
        }

        Page::fixTree();
        Page::rebuildPaths();
    }

    public function down(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            $table->dropIndex(NestedSet::getDefaultColumns());
            $table->dropColumn(['paths', NestedSet::LFT, NestedSet::RGT]);
        });
    }
};
