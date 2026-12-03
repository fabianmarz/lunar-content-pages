<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const int JSON_FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

    /**
     * The table is replaced instead of altered in place: on SQLite every column change that
     * touches a foreign key rebuilds the table, and with foreign keys enforced the rebuild
     * cascades the self-referencing `parent_id` and silently deletes nested rows. The
     * replacement table is filled before the old one is dropped and nothing references the
     * old table, so no cascade can fire.
     */
    public function up(): void
    {
        $this->clearInterruptedRun();

        Schema::create('menus', function (Blueprint $table) {
            $table->id();
            $table->string('handle', 64)->unique();
            $table->string('name');
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
        });

        Schema::create('navigation_items_next', function (Blueprint $table) {
            $table->id();
            // Nullable only because SQLite cannot tighten it later: model, importer and validation set it.
            $table->foreignId('menu_id')->nullable()->constrained('menus')->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('navigation_items_next')->cascadeOnDelete();
            $table->string('type', 16)->default('link');
            $table->string('linkable_type', 16)->nullable();
            $table->unsignedBigInteger('linkable_id')->nullable();
            $table->json('label')->nullable();
            $table->json('url')->nullable();
            $table->boolean('new_tab')->default(false);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
            $table->index(['linkable_type', 'linkable_id'], 'navigation_items_linkable_index');
        });

        $this->backfill();

        Schema::drop('navigation_items');
        Schema::rename('navigation_items_next', 'navigation_items');
    }

    /**
     * Product and collection items cannot be represented in the old shape and are dropped.
     */
    public function down(): void
    {
        Schema::dropIfExists('navigation_items_prev');

        Schema::create('navigation_items_prev', function (Blueprint $table) {
            $table->id();
            $table->string('navigation')->index('navigation_items_navigation_index');
            $table->foreignId('parent_id')->nullable()->constrained('navigation_items_prev')->cascadeOnDelete();
            $table->foreignId('page_id')->nullable()->constrained('pages')->cascadeOnDelete();
            $table->json('label')->nullable();
            $table->string('url')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        $handles = DB::table('menus')->pluck('handle', 'id');
        $kept = [];

        foreach (DB::table('navigation_items')->whereIn('type', ['link', 'page'])->orderBy('id')->get() as $item) {
            $map = $item->url === null ? [] : (array) json_decode($item->url, true);
            $pageId = $item->type === 'page' && $item->linkable_type === 'page' ? $item->linkable_id : null;

            if ($pageId !== null && ! DB::table('pages')->where('id', $pageId)->exists()) {
                $pageId = null;
            }

            $kept[$item->id] = $item->parent_id;

            DB::table('navigation_items_prev')->insert([
                'id' => $item->id,
                'navigation' => $handles[$item->menu_id] ?? 'main',
                'page_id' => $pageId,
                'label' => $item->label,
                'url' => collect($map)->first(fn ($value) => is_string($value) && $value !== ''),
                'position' => $item->position,
                'created_at' => $item->created_at,
                'updated_at' => $item->updated_at,
            ]);
        }

        foreach ($kept as $id => $parentId) {
            if ($parentId !== null && array_key_exists($parentId, $kept)) {
                DB::table('navigation_items_prev')->where('id', $id)->update(['parent_id' => $parentId]);
            }
        }

        Schema::drop('navigation_items');
        Schema::rename('navigation_items_prev', 'navigation_items');
        Schema::drop('menus');
    }

    /**
     * MySQL cannot roll DDL back: a run that failed while backfilling leaves `menus` and the
     * replacement table behind next to the untouched old table, and every retry would die on
     * "table already exists". While the old shape is still in place nothing in them is
     * authoritative, so they are dropped and the run starts clean.
     */
    private function clearInterruptedRun(): void
    {
        if (! Schema::hasColumn('navigation_items', 'navigation')) {
            return;
        }

        Schema::dropIfExists('navigation_items_next');
        Schema::dropIfExists('menus');
    }

    /**
     * Read straight from Lunar's (prefixed) languages table: on fresh installs it may not exist yet.
     *
     * @return list<string>
     */
    private function languageCodes(): array
    {
        $table = config('lunar.database.table_prefix', 'lunar_').'languages';

        $codes = Schema::hasTable($table) ? DB::table($table)->pluck('code')->all() : [];

        return $codes === [] ? [(string) config('app.locale')] : array_values($codes);
    }

    private function backfill(): void
    {
        $items = DB::table('navigation_items')->orderBy('id')->get();

        if ($items->isEmpty()) {
            return;
        }

        $codes = $this->languageCodes();
        $now = now();
        $menuIds = [];
        $used = [];

        foreach ($items->pluck('navigation')->unique()->sort()->values() as $value) {
            $value = (string) $value;
            $handle = preg_match('/^[a-z0-9_-]{1,64}$/', $value) === 1
                ? $value
                : (Str::substr(Str::slug($value, '-'), 0, 64) ?: 'menu');

            $base = $handle;
            $suffix = 2;

            while (isset($used[$handle])) {
                $handle = Str::substr($base, 0, 64 - strlen("-{$suffix}")).'-'.$suffix++;
            }

            $used[$handle] = true;

            $menuIds[$value] = DB::table('menus')->insertGetId([
                'handle' => $handle,
                'name' => Str::headline($value),
                'revision' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        foreach ($items as $item) {
            $isPage = $item->page_id !== null;
            $url = (string) $item->url;

            DB::table('navigation_items_next')->insert([
                'id' => $item->id,
                'menu_id' => $menuIds[(string) $item->navigation],
                'type' => $isPage ? 'page' : 'link',
                'linkable_type' => $isPage ? 'page' : null,
                'linkable_id' => $isPage ? $item->page_id : null,
                'label' => $item->label,
                'url' => ! $isPage && $url !== ''
                    ? json_encode(array_fill_keys($codes, $url), self::JSON_FLAGS)
                    : null,
                'new_tab' => false,
                'position' => $item->position,
                'created_at' => $item->created_at,
                'updated_at' => $item->updated_at,
            ]);
        }

        // Parents are set after all rows exist, so row order cannot violate the self reference.
        foreach ($items->whereNotNull('parent_id') as $item) {
            DB::table('navigation_items_next')->where('id', $item->id)->update(['parent_id' => $item->parent_id]);
        }
    }
};
