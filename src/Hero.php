<?php

namespace LunarContentPages;

use LunarContentPages\Fields\Field;
use LunarContentPages\Fields\Media;
use LunarContentPages\Fields\RichText;
use LunarContentPages\Fields\Select;
use LunarContentPages\Fields\Textarea;

/**
 * Page-level hero: stored per language in `pages.hero`, edited above the block list.
 */
class Hero
{
    /**
     * @return array<int, Field>
     */
    public static function fields(): array
    {
        return [
            Select::make('variant', 'Variant')
                ->options([
                    ['value' => 'FullWidth', 'label' => 'Full width'],
                    ['value' => 'ImageLeft', 'label' => 'Image left'],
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

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return collect(self::fields())->flatMap(fn (Field $field) => $field->ruleSet())->all();
    }

    /**
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return collect(self::fields())->mapWithKeys(fn (Field $field) => [$field->key() => $field->defaultValue()])->all();
    }

    /**
     * @return array<string, mixed>
     */
    public static function schema(): array
    {
        return [
            'fields' => array_map(fn (Field $field) => $field->toSchema(), self::fields()),
            'defaults' => self::defaults(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, int>
     */
    public static function mediaIds(array $data): array
    {
        $ids = [];

        foreach (self::fields() as $field) {
            array_push($ids, ...$field->mediaIds($data[$field->key()] ?? null));
        }

        return $ids;
    }
}
