<?php

namespace LunarContentPages\Exceptions;

use RuntimeException;

final class PageHasChildren extends RuntimeException
{
    public function __construct(public readonly int $childCount)
    {
        parent::__construct(__('content-pages::pages.delete_blocked_children', ['count' => $childCount]));
    }
}
