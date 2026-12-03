<?php

namespace LunarContentPages\Rendering;

use Illuminate\Support\Collection;
use LunarContentPages\Blocks\BlockRegistry;
use LunarContentPages\Fields\Field;
use LunarContentPages\Fields\Repeater;
use LunarContentPages\Hero;
use LunarContentPages\Models\Page;
use LunarContentPages\Support\Languages;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Turns a stored page into plain render data: enabled blocks only, media ids resolved to URLs.
 * Storefront views consume this array; they never touch the editor classes, and nothing in the
 * shop (catalog, cart, checkout) depends on this package.
 */
class PageRenderer
{
    /**
     * @return array{title: string|null, hero: array<string, mixed>, blocks: array<int, array{id: string, type: string, data: array<string, mixed>}>}
     */
    public function render(Page $page, ?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $hero = $page->heroFor($locale);
        $blocks = array_values(array_filter(
            $page->blocksFor($locale),
            fn (array $block) => ($block['enabled'] ?? true) && BlockRegistry::has($block['type'] ?? ''),
        ));

        $mediaIds = Hero::mediaIds($hero);

        foreach ($blocks as $block) {
            array_push($mediaIds, ...BlockRegistry::mediaIds($block['type'], $block['data'] ?? []));
        }

        $media = Media::query()->whereIn('id', array_unique($mediaIds))->get()->keyBy('id');

        return [
            'title' => $this->title($page, $locale),
            'hero' => $this->resolve($hero + Hero::defaults(), Hero::fields(), $media),
            'blocks' => array_map(function (array $block) use ($media) {
                $fields = (new (BlockRegistry::types()[$block['type']]))->fields();

                return [
                    'id' => $block['id'],
                    'type' => $block['type'],
                    'data' => $fields === [] && $block['type'] === 'image'
                        ? $this->resolveImage($block['data'] ?? [], $media)
                        : $this->resolve($block['data'] ?? [], $fields, $media),
                ];
            }, $blocks),
        ];
    }

    /**
     * The title in the requested language, else the default language's, from the raw map:
     * never the request locale and never an arbitrary first stored value.
     */
    private function title(Page $page, string $locale): ?string
    {
        $titles = (array) $page->title;

        foreach ([$locale, Languages::defaultCode()] as $code) {
            $title = $titles[$code] ?? null;

            if (is_string($title) && trim($title) !== '') {
                return $title;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, Field>  $fields
     * @param  Collection<int, Media>  $media
     * @return array<string, mixed>
     */
    private function resolve(array $data, array $fields, $media): array
    {
        foreach ($fields as $field) {
            $value = $data[$field->key()] ?? null;

            if ($field->type() === 'media') {
                $data[$field->key()] = $this->file($media->get((int) $value));
            } elseif ($field->type() === 'repeater') {
                /** @var Repeater $field */
                $data[$field->key()] = array_map(
                    fn ($row) => $this->resolve((array) $row, $field->subFields(), $media),
                    (array) $value,
                );
            } elseif ($value === null) {
                // Empty inputs reach storage as null (Laravel converts empty strings), so a field
                // saved blank renders with the same value a fresh block starts with.
                $data[$field->key()] = $field->defaultValue();
            }
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  Collection<int, Media>  $media
     * @return array<string, mixed>
     */
    private function resolveImage(array $data, $media): array
    {
        $data['media'] = $this->file($media->get((int) ($data['media_id'] ?? 0)));

        return $data;
    }

    /**
     * @return array{id: int, url: string, path: string, name: string, alt: string}|null
     */
    private function file(?Media $media): ?array
    {
        return $media === null ? null : [
            'id' => $media->id,
            'url' => $media->getUrl(),
            'path' => $media->getPathRelativeToRoot(),
            'name' => $media->file_name,
            'alt' => (string) $media->getCustomProperty('alt', ''),
        ];
    }
}
