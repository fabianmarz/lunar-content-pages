<?php

namespace LunarContentPages\Exceptions;

use RuntimeException;

final class PageHasChildren extends RuntimeException
{
    public function __construct(public readonly int $childCount)
    {
        parent::__construct(__('cms::cms.delete_blocked_children', ['count' => $childCount]));
    }
}
