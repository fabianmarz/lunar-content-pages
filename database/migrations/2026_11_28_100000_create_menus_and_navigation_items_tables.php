<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('menus', function (Blueprint $table) {
            $table->id();
            $table->string('handle', 64)->unique();
            $table->string('name');
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
        });

        Schema::create('navigation_items', function (Blueprint $table) {
            $table->id();
            // Nullable only because SQLite cannot tighten it later: model, importer and validation set it.
            $table->foreignId('menu_id')->nullable()->constrained('menus')->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('navigation_items')->cascadeOnDelete();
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
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('navigation_items');
        Schema::dropIfExists('menus');
    }
};
