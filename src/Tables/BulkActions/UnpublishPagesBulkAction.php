<?php

namespace LunarContentPages\Tables\BulkActions;

use Lunar\Panel\Support\Position;
use Lunar\Panel\Tables\TableBulkAction;
use LunarContentPages\ContentPagesSection;

class UnpublishPagesBulkAction extends TableBulkAction
{
    public function key(): string
    {
        return 'unpublish';
    }

    public function label(): string
    {
        return __('content-pages::pages.bulk_unpublish');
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
        return 'undo';
    }

    public function method(): string
    {
        return 'post';
    }

    public function url(): ?string
    {
        return route('panel.content.pages.bulk.unpublish');
    }
}
