<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Lunar\Core\Models\Url;
use LunarContentPages\Models\Page;

/**
 * The package moved from the `LunarCms` namespace to `LunarContentPages`. Pages are referenced
 * polymorphically by their class name (url rows, media), so existing rows are repointed.
 */
return new class extends Migration
{
    private const string LEGACY_CLASS = 'LunarCms\\Models\\Page';

    public function up(): void
    {
        $this->repoint(self::LEGACY_CLASS, Page::class);
    }

    public function down(): void
    {
        $this->repoint(Page::class, self::LEGACY_CLASS);
    }

    private function repoint(string $from, string $to): void
    {
        foreach ([[(new Url)->getTable(), 'element_type'], ['media', 'model_type']] as [$table, $column]) {
            if (Schema::hasTable($table)) {
                DB::table($table)->where($column, $from)->update([$column => $to]);
            }
        }
    }
};
