<?php

namespace LunarContentPages;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;
use Lunar\Panel\Navigation\NavigationItem;
use Lunar\Panel\Navigation\NavigationRegistry;
use Lunar\Panel\Sections\Catalog\CatalogSection;
use Lunar\Panel\Sections\Section;
use LunarContentPages\Actions\ViewOnStorefrontPageAction;
use LunarContentPages\Http\Controllers\LinkTargetController;
use LunarContentPages\Http\Controllers\MenuController;
use LunarContentPages\Http\Controllers\MenuTreeController;
use LunarContentPages\Http\Controllers\PageBulkController;
use LunarContentPages\Http\Controllers\PageController;
use LunarContentPages\Http\Controllers\PageMediaController;
use LunarContentPages\Http\Controllers\PageUrlController;
use LunarContentPages\Http\Controllers\StorefrontLinkController;
use LunarContentPages\Tables\MenusTableExtension;
use LunarContentPages\Tables\PagesTableExtension;

class ContentPagesSection extends Section
{
    /**
     * Manifest permission gating routes (can: middleware) and the navigation
     * item together. Seeded by the pages migration on the staff guard.
     */
    public const PERMISSION = 'content:manage-pages';

    /**
     * Catalog record types that get storefront links, with the panel permission that
     * manages them (identical to the catalog section and the media slots).
     *
     * @var array<string, string>
     */
    public const array STOREFRONT_PERMISSIONS = [
        'product' => CatalogSection::PRODUCTS_PERMISSION,
        'brand' => CatalogSection::BRANDS_PERMISSION,
        'collection' => CatalogSection::COLLECTIONS_PERMISSION,
    ];

    /**
     * Type segment (product, brand, collection) of a catalog record, or null for other models.
     */
    public static function storefrontTypeFor(Model $model): ?string
    {
        $alias = $model->getMorphClass();

        return array_key_exists($alias, self::STOREFRONT_PERMISSIONS) ? $alias : null;
    }

    public function key(): string
    {
        return 'content-pages';
    }

    public function label(): string
    {
        return __('content-pages::pages.nav_group');
    }

    public function navigation(NavigationRegistry $registry): void
    {
        $registry->group('content', __('content-pages::pages.nav_group'));
        $registry->addItem('content', new NavigationItem(
            key: 'pages',
            label: 'content-pages::pages.nav_pages',
            icon: 'globe',
            route: 'panel.content.pages.index',
            permission: self::PERMISSION,
        ));
        $registry->addItem('content', new NavigationItem(
            key: 'menus',
            label: 'content-pages::pages.nav_menus',
            icon: 'menu',
            route: 'panel.content.menus.index',
            permission: self::PERMISSION,
        ));
    }

    /**
     * Opt this add-on's lang groups into the panel's translations endpoint, so
     * its Vue pages can translate through vue-i18n with `t('content-pages::pages.*')`.
     *
     * @return array<int, string>
     */
    public function langNamespaces(): array
    {
        return ['content-pages'];
    }

    /**
     * @return array<string, array<int, class-string>>
     */
    public function tableExtensions(): array
    {
        return [
            'content.pages.index' => [PagesTableExtension::class],
            'content.menus.index' => [MenusTableExtension::class],
        ];
    }

    /**
     * @return array<string, array<int, class-string>>
     */
    public function pageActions(): array
    {
        return [
            'products.edit' => [ViewOnStorefrontPageAction::class],
            'brands.edit' => [ViewOnStorefrontPageAction::class],
            'collections.edit' => [ViewOnStorefrontPageAction::class],
        ];
    }

    public function routes(): ?Closure
    {
        return function (): void {
            // Own group, not gated by `can:content:manage-pages`: the controller authorises per type.
            Route::prefix('content/storefront')
                ->name('panel.content.storefront.')
                ->group(function (): void {
                    Route::get('{type}/{id}/view', [StorefrontLinkController::class, 'view'])
                        ->where(['type' => 'product|brand|collection', 'id' => '[0-9]+'])
                        ->name('view');
                });

            Route::middleware('can:'.self::PERMISSION)
                ->prefix('content')
                ->name('panel.content.pages.')
                ->group(function (): void {
                    Route::get('pages', [PageController::class, 'index'])->name('index');
                    Route::get('pages/create', [PageController::class, 'create'])->name('create');
                    Route::post('pages', [PageController::class, 'store'])->name('store');
                    // Registered before the `pages/{page}` routes: `pages/bulk/publish` would
                    // otherwise bind `page=bulk` and `DELETE pages/bulk` would hit destroy.
                    Route::post('pages/bulk/publish', [PageBulkController::class, 'publish'])->name('bulk.publish');
                    Route::post('pages/bulk/unpublish', [PageBulkController::class, 'unpublish'])->name('bulk.unpublish');
                    Route::delete('pages/bulk', [PageBulkController::class, 'destroy'])->name('bulk.destroy');
                    Route::get('pages/{page}/edit', [PageController::class, 'edit'])->name('edit');
                    Route::put('pages/{page}', [PageController::class, 'update'])->name('update');
                    Route::delete('pages/{page}', [PageController::class, 'destroy'])->name('destroy');
                    Route::get('pages/{page}/view', [PageController::class, 'view'])->name('view');
                    Route::post('pages/{page}/publish', [PageController::class, 'publish'])->name('publish');
                    Route::post('pages/{page}/unpublish', [PageController::class, 'unpublish'])->name('unpublish');
                    Route::post('pages/{page}/move', [PageController::class, 'move'])->name('move');
                    Route::post('pages/{page}/media', [PageMediaController::class, 'store'])->name('media.store');
                    Route::post('pages/{page}/urls', [PageUrlController::class, 'store'])->name('urls.store');
                    Route::put('pages/{page}/urls/{url}', [PageUrlController::class, 'update'])->name('urls.update');
                    Route::delete('pages/{page}/urls/{url}', [PageUrlController::class, 'destroy'])->name('urls.destroy');
                });

            Route::middleware('can:'.self::PERMISSION)
                ->prefix('content')
                ->name('panel.content.')
                ->group(function (): void {
                    Route::get('menus', [MenuController::class, 'index'])->name('menus.index');
                    // Registered before the `menus/{menu}` routes so `create` never binds as a menu.
                    Route::get('menus/create', [MenuController::class, 'create'])->name('menus.create');
                    Route::post('menus', [MenuController::class, 'store'])->name('menus.store');
                    Route::get('menus/{menu}/edit', [MenuController::class, 'edit'])->whereNumber('menu')->name('menus.edit');
                    Route::put('menus/{menu}/tree', [MenuTreeController::class, 'update'])->whereNumber('menu')->name('menus.tree');
                    Route::delete('menus/{menu}', [MenuController::class, 'destroy'])->whereNumber('menu')->name('menus.destroy');
                    Route::get('link-targets', [LinkTargetController::class, 'search'])->name('link-targets');
                });
        };
    }
}
