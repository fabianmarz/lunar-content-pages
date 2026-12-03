<?php

namespace LunarContentPages\Tables\Actions;

use Lunar\Panel\Support\Position;
use Lunar\Panel\Tables\TableAction;
use LunarContentPages\ContentPagesSection;
use LunarContentPages\Models\Page;
use LunarContentPages\PageStatus;

class PublishPageAction extends TableAction
{
    public function key(): string
    {
        return 'publish';
    }

    public function label(): string
    {
        return __('content-pages::pages.action_publish');
    }

    public function position(): Position
    {
        return Position::priority(30);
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

    /**
     * @param  Page  $record
     */
    public function url(mixed $record = null): ?string
    {
        return $record->status === PageStatus::Published ? null : route('panel.content.pages.publish', $record);
    }
}
