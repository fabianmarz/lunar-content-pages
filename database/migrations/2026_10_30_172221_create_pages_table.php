<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Lunar\Nestedset\NestedSet;
use Spatie\Permission\Models\Permission;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('pages')->nullOnDelete();
            $table->json('title')->nullable();
            $table->json('slug')->nullable();
            $table->json('paths')->nullable();
            $table->string('status')->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->json('blocks')->nullable();
            $table->unsignedInteger(NestedSet::LFT)->default(0);
            $table->unsignedInteger(NestedSet::RGT)->default(0);
            $table->timestamps();
            $table->index(NestedSet::getDefaultColumns());
        });

        // The panel's gate only grants handles present in the manifest, which
        // reads spatie permission rows — the row must exist or the handle
        // denies for everyone.
        Permission::firstOrCreate([
            'name' => 'content:manage-pages',
            'guard_name' => config('lunar.staff.guard', 'staff'),
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pages');

        Permission::where('name', 'content:manage-pages')->delete();
    }
};
