<?php

// Code Archaeology config. Commit this file. Paths are relative to the project root.
// Remove any key to use its default.

return [
    // Folders to dig (default: ['src'])
    'paths' => ['src', 'app'],

    // Folders and files to skip (default: ['vendor'])
    'exclude' => ['vendor', 'storage', 'bootstrap/cache', 'tests/fixtures'],

    // Code the framework calls for you — never mark these as fossils (default: ['*Test'])
    'entry_points' => [
        'App\\Http\\Controllers\\*',
        'App\\Http\\Middleware\\*',
        'App\\Console\\Commands\\*',
        'App\\Listeners\\*',
        'App\\Policies\\*',
        '*Test',
        '*Attribute',
        '*scope*',
    ],

    // Thresholds
    'fossil_min_age_days'       => 365,
    'living_fossil_min_years'   => 3,
    'living_fossil_min_refs'    => 5,
    'erosion_top_percent'       => 10,
];
