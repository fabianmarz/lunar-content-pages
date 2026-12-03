<?php

namespace LunarContentPages\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Lunar\Core\Models\Brand;
use Lunar\Core\Models\Collection;
use Lunar\Core\Models\Product;
use LunarContentPages\ContentPagesSection;
use LunarContentPages\Contracts\StorefrontUrlResolver;
use LunarContentPages\Support\Languages;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Storefront links for catalog records. The type segment maps to a model class through a
 * fixed table, never from user input, and is authorised by type (catalog permissions).
 */
class StorefrontLinkController
{
    /** @var array<string, class-string<Model>> */
    private const array MODELS = [
        'product' => Product::class,
        'brand' => Brand::class,
        'collection' => Collection::class,
    ];

    public function view(Request $request, string $type, int $id): SymfonyResponse
    {
        $model = $this->authorisedModel($request, $type, $id);

        abort_unless(app()->bound(StorefrontUrlResolver::class), 404);

        $url = app(StorefrontUrlResolver::class)->modelUrl($model, Languages::defaultCode());

        abort_if($url === null, 404);

        return Inertia::location($url);
    }

    private function authorisedModel(Request $request, string $type, int $id): Model
    {
        abort_unless(isset(self::MODELS[$type]), 404);

        $user = $request->user('staff');

        abort_unless($user !== null && $user->can(ContentPagesSection::STOREFRONT_PERMISSIONS[$type]), 403);

        return self::MODELS[$type]::query()->findOrFail($id);
    }
}
