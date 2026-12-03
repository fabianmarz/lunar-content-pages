<?php

namespace LunarContentPages\Actions;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Lunar\Panel\Actions\PageAction;
use Lunar\Panel\Support\Position;
use LunarContentPages\ContentPagesSection;
use LunarContentPages\Contracts\StorefrontUrlResolver;
use LunarContentPages\Support\Languages;

/**
 * "View page" header button on product, brand and collection edit pages. It opens the
 * default-language storefront URL; per-language links live in the StorefrontUrls slot.
 */
class ViewOnStorefrontPageAction extends PageAction
{
    public function key(): string
    {
        return 'view-on-storefront';
    }

    public function label(): string
    {
        return __('content-pages::pages.action_view_storefront');
    }

    public function icon(): ?string
    {
        return 'externalLink';
    }

    public function primary(): bool
    {
        return true;
    }

    public function position(): Position
    {
        return Position::priority(5);
    }

    public function visible(mixed $context = null, ?Authenticatable $user = null): bool
    {
        if (! $context instanceof Model || $user === null) {
            return false;
        }

        $type = ContentPagesSection::storefrontTypeFor($context);

        if ($type === null || ! $user->can(ContentPagesSection::STOREFRONT_PERMISSIONS[$type])) {
            return false;
        }

        return app(StorefrontUrlResolver::class)->modelUrl($context, Languages::defaultCode()) !== null;
    }

    public function url(mixed $context = null): ?string
    {
        $type = $context instanceof Model ? ContentPagesSection::storefrontTypeFor($context) : null;

        if ($type === null) {
            return null;
        }

        return route('panel.content.storefront.view', [
            'type' => $type,
            'id' => $context->getKey(),
        ]);
    }
}
