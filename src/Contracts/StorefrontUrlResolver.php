<?php

namespace LunarContentPages\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * Turns a public page path into an absolute storefront URL. The host application
 * binds the implementation; the content pages add-on never owns URL logic.
 */
interface StorefrontUrlResolver
{
    public function url(string $path, ?string $locale = null): string;

    /**
     * Absolute public URL of a catalog model (product, collection, ...) in the given language,
     * or null when it has none. The host application decides the policy: unpublished models,
     * unlinkable types and missing url rows all yield null.
     */
    public function modelUrl(Model $model, ?string $locale = null): ?string;
}
