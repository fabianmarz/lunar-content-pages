<?php

namespace LunarContentPages\Tables\Actions;

use Lunar\Panel\Support\Position;
use Lunar\Panel\Tables\TableAction;
use LunarContentPages\ContentPagesSection;
use LunarContentPages\Models\Page;

class EditPageAction extends TableAction
{
    public function key(): string
    {
        return 'edit';
    }

    public function label(): string
    {
        return __('content-pages::pages.action_edit');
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
        return 'edit';
    }

    public function method(): string
    {
        return 'get';
    }

    public function primary(): bool
    {
        return true;
    }

    /**
     * @param  Page  $record
     */
    public function url(mixed $record = null): ?string
    {
        return route('panel.content.pages.edit', $record);
    }
}
