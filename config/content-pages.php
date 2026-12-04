<?php

return [
    // Master switch: gates panel navigation, routes and the block editor
    // bundle. Models, rendering and storefront consumers keep working —
    // disabling hides the editing UI, it does not unpublish content.
    'enabled' => env('CONTENT_PAGES_ENABLED', true),
];
