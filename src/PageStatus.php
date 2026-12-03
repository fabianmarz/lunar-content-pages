<?php

namespace LunarContentPages;

enum PageStatus: string
{
    case Draft = 'draft';

    case Published = 'published';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('cms::cms.status_draft'),
            self::Published => __('cms::cms.status_published'),
        };
    }

    /**
     * Tone understood by the panel's StatusBadge.
     */
    public function tone(): string
    {
        return match ($this) {
            self::Draft => 'warn',
            self::Published => 'sage',
        };
    }
}
