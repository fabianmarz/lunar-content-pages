<?php

namespace LunarContentPages\Blocks;

use LunarContentPages\Fields\Media;
use LunarContentPages\Fields\Repeater;
use LunarContentPages\Fields\Text;
use LunarContentPages\Fields\Textarea;

class GalleryBlock extends Block
{
    public function label(): string
    {
        return 'Gallery';
    }

    public function icon(): string
    {
        return 'image';
    }

    public function fields(): array
    {
        return [
            Text::make('headline', 'Headline')
                ->rules(['max:255']),
            Textarea::make('description', 'Description'),
            Repeater::make('images', 'Images')
                ->fields([
                    Media::make('media_id', 'Image')
                        ->required()
                        ->cols(1),
                    Text::make('alt', 'Alt text')
                        ->cols(1)
                        ->rules(['max:255']),
                ]),
        ];
    }
}
