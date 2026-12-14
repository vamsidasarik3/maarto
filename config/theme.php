<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Administration Theme
    |--------------------------------------------------------------------------
    |
    | Single configuration key to switch the global Maarto admin appearance.
    | Supported values: light, dark, blue, minimal
    |
    | Override in .env with:
    |   ADMIN_THEME=blue
    |
    */
    'default' => env('ADMIN_THEME', 'light'),

    /*
    |--------------------------------------------------------------------------
    | Available Themes
    |--------------------------------------------------------------------------
    */
    'available' => [
        'light' => 'Light Professional',
        'dark' => 'Dark Professional',
        'blue' => 'Modern Blue SaaS',
        'minimal' => 'Minimal Neutral',
    ],

];
