<?php

namespace LunarContentPages\Tables\Actions;

use Lunar\Panel\Support\Position;
use Lunar\Panel\Tables\TableAction;
use LunarContentPages\ContentPagesSection;
use LunarContentPages\Models\Page;
use LunarContentPages\PageStatus;

class UnpublishPageAction extends TableAction
{
    public function key(): string
    {
        return 'unpublish';
    }

    public function label(): string
    {
        return __('content-pages::pages.action_unpublish');
    }

    public function position(): Position
    {
        return Position::priority(40);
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

    /**
     * @param  Page  $record
     */
    public function url(mixed $record = null): ?string
    {
        return $record->status === PageStatus::Draft ? null : route('panel.content.pages.unpublish', $record);
    }
}
