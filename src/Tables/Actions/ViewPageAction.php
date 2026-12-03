<?php

namespace LunarContentPages\Tables\Actions;

use Lunar\Panel\Support\Position;
use Lunar\Panel\Tables\TableAction;
use LunarContentPages\ContentPagesSection;
use LunarContentPages\Models\Page;

class ViewPageAction extends TableAction
{
    public function key(): string
    {
        return 'view';
    }

    public function label(): string
    {
        return __('content-pages::pages.action_view');
    }

    public function position(): Position
    {
        return Position::priority(20);
    }

    public function permission(): ?string
    {
        return ContentPagesSection::PERMISSION;
    }

    public function icon(): ?string
    {
        return 'externalLink';
    }

    public function method(): string
    {
        return 'get';
    }

    /**
     * @param  Page  $record
     */
    public function url(mixed $record = null): ?string
    {
        return $record->url() === null ? null : route('panel.content.pages.view', $record);
    }
}
