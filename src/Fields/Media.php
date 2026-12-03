<?php

namespace LunarContentPages\Fields;

/**
 * Reference to a file in the media library (Spatie media row id).
 */
class Media extends Field
{
    public function type(): string
    {
        return 'media';
    }

    public function baseRules(): array
    {
        return ['integer', 'exists:media,id'];
    }

    public function mediaIds(mixed $value): array
    {
        return is_numeric($value) && (int) $value > 0 ? [(int) $value] : [];
    }

    public function fallbackDefault(): mixed
    {
        return null;
    }
}
