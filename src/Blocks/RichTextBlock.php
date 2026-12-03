<?php

namespace LunarContentPages\Blocks;

use LunarContentPages\Fields\RichText;

class RichTextBlock extends Block
{
    public function label(): string
    {
        return 'Rich text';
    }

    public function icon(): string
    {
        return 'type';
    }

    public function fields(): array
    {
        return [
            RichText::make('content', 'Content')
                ->required()
                ->cols(2),
        ];
    }
}
