<?php

namespace LunarContentPages\Tables\BulkActions;

use Lunar\Panel\Support\Position;
use Lunar\Panel\Tables\TableBulkAction;
use LunarContentPages\ContentPagesSection;

class DeletePagesBulkAction extends TableBulkAction
{
    public function key(): string
    {
        return 'delete';
    }

    public function label(): string
    {
        return __('content-pages::pages.bulk_delete');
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
        return 'trash';
    }

    public function method(): string
    {
        return 'delete';
    }

    public function url(): ?string
    {
        return route('panel.content.pages.bulk.destroy');
    }

    public function confirmationMessage(): ?string
    {
        return __('content-pages::pages.confirm_bulk_delete');
    }
}
