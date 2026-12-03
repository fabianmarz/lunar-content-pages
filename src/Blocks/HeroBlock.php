<?php

namespace LunarContentPages\Blocks;

use LunarContentPages\Fields\Media;
use LunarContentPages\Fields\RichText;
use LunarContentPages\Fields\Select;
use LunarContentPages\Fields\Textarea;

class HeroBlock extends Block
{
    public function label(): string
    {
        return 'Hero';
    }

    public function icon(): string
    {
        return 'image';
    }

    public function fields(): array
    {
        return [
            Select::make('variant', 'Variant')
                ->options([
                    [
                        'value' => 'FullWidth',
                        'label' => 'Full width',
                    ],
                    [
                        'value' => 'ImageLeft',
                        'label' => 'Image left',
                    ],
                ])
                ->default('FullWidth')
                ->cols(1),
            Media::make('image', 'Hero image')
                ->cols(1),
            Textarea::make('headline', 'Headline'),
            RichText::make('lead', 'Lead'),
            Media::make('page_image', 'Page image')
                ->cols(1),
        ];
    }
}
