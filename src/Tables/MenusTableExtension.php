<?php

namespace LunarContentPages\Tables;

use Lunar\Panel\Tables\TableExtension;
use LunarContentPages\Tables\Actions\DeleteMenuAction;
use LunarContentPages\Tables\Actions\EditMenuAction;

/**
 * Registered for the `content.menus.index` table id by ContentPagesSection::tableExtensions().
 */
class MenusTableExtension extends TableExtension
{
    public function actions(): array
    {
        return [
            EditMenuAction::class,
            DeleteMenuAction::class,
        ];
    }
}
