<?php

namespace LunarContentPages\Tables;

use Lunar\Panel\Tables\TableExtension;
use LunarContentPages\Tables\Actions\DeletePageAction;
use LunarContentPages\Tables\Actions\EditPageAction;
use LunarContentPages\Tables\Actions\PublishPageAction;
use LunarContentPages\Tables\Actions\UnpublishPageAction;
use LunarContentPages\Tables\Actions\ViewPageAction;
use LunarContentPages\Tables\BulkActions\DeletePagesBulkAction;
use LunarContentPages\Tables\BulkActions\PublishPagesBulkAction;
use LunarContentPages\Tables\BulkActions\UnpublishPagesBulkAction;

/**
 * Registered for the `content.pages.index` table id by ContentPagesSection::tableExtensions().
 */
class PagesTableExtension extends TableExtension
{
    public function actions(): array
    {
        return [
            EditPageAction::class,
            ViewPageAction::class,
            PublishPageAction::class,
            UnpublishPageAction::class,
            DeletePageAction::class,
        ];
    }

    public function bulkActions(): array
    {
        return [
            PublishPagesBulkAction::class,
            UnpublishPagesBulkAction::class,
            DeletePagesBulkAction::class,
        ];
    }
}
