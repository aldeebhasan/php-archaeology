<?php

// Code Archaeology config. Commit this file. Paths are relative to the project root.
// Remove any key to use its default.

return [
    // Folders to dig (default: ['src'])
    'paths' => ['src', 'app'],

    // Folders and files to skip (default: ['vendor'])
    'exclude' => ['vendor', 'storage', 'bootstrap/cache', 'tests/fixtures'],

    // Framework conventions that are never fossils (controllers, policies, scopes…): 'laravel', 'symfony' or null.
    // `archaeo init` sets this from composer.json. See the README for what each preset covers.
    'preset' => null,

    // More code that is called for you, on top of the preset — never mark these as fossils (default: ['*Test'])
    // Patterns match FQNs with fnmatch, e.g. 'App\\Legacy\\Api\\*' or '*::handle*'.
    'entry_points' => [
        '*Test',
    ],

    // Thresholds
    'fossil_min_age_days'       => 365,
    'living_fossil_min_years'   => 3,
    'living_fossil_min_refs'    => 5,
    'erosion_top_percent'       => 10,
];
