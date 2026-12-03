<?php

namespace LunarContentPages\Tables\BulkActions;

use Lunar\Panel\Support\Position;
use Lunar\Panel\Tables\TableBulkAction;
use LunarContentPages\ContentPagesSection;

class PublishPagesBulkAction extends TableBulkAction
{
    public function key(): string
    {
        return 'publish';
    }

    public function label(): string
    {
        return __('content-pages::pages.bulk_publish');
    }

    public function position(): Position
    {
        return Position::priority(10);
    }

    public function permission(): ?string
    {
        return ContentPagesSection::PERMISSION;
    }

    public function icon(): ?string
    {
        return 'eye';
    }

    public function method(): string
    {
        return 'post';
    }

    public function url(): ?string
    {
        return route('panel.content.pages.bulk.publish');
    }
}
