<?php

namespace LunarContentPages\Tables\Actions;

use Lunar\Panel\Support\Position;
use Lunar\Panel\Tables\TableAction;
use LunarContentPages\ContentPagesSection;
use LunarContentPages\Models\Page;

class DeletePageAction extends TableAction
{
    public function key(): string
    {
        return 'delete';
    }

    public function label(): string
    {
        return __('content-pages::pages.action_delete');
    }

    public function position(): Position
    {
        return Position::priority(90);
    }

    public function permission(): ?string
    {
        return ContentPagesSection::PERMISSION;
    }

    public function icon(): ?string
    {
        return 'trash';
    }

    public function method(): string
    {
        return 'delete';
    }

    public function confirmationMessage(): ?string
    {
        return __('content-pages::pages.confirm_delete_page');
    }

    /**
     * @param  Page  $record
     */
    public function url(mixed $record = null): ?string
    {
        return route('panel.content.pages.destroy', $record);
    }
}
