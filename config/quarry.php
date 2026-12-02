<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Component prefix
    |--------------------------------------------------------------------------
    |
    | Components are copied to resources/views/components/{prefix} and used as
    | <x-{prefix}.button>. Lowercase letters, numbers and dashes only.
    |
    */
    'prefix' => 'ui',

    /*
    |--------------------------------------------------------------------------
    | Paths (relative to the application base path)
    |--------------------------------------------------------------------------
    */
    'paths' => [
        'components' => 'resources/views/components',
        'css' => 'resources/css/quarry.css',
        'css_entry' => 'resources/css/app.css',
    ],

    'editor' => [
        // true  = the component loads Quill 2 from jsDelivr via @assets.
        // false = your app loads Quill globally (npm + Vite or a CDN tag in the layout).
        'load_quill' => false,
    ],

    'select' => [
        // Eloquent models the select is allowed to query. Empty = every model is refused.
        // e.g. App\Models\Employee::class
        'allowed_models' => [],
    ],

    'livewire' => [
        // null = follow Livewire's own setting for the lightning-bolt filename prefix.
        // Set true/false to force it.
        'emoji' => null,
    ],

];
