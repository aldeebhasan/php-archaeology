<?php

declare(strict_types=1);

namespace CodeArchaeology\Project;

/**
 * Entry points a framework calls by convention (D29). They add to the config's own `entry_points`.
 * Patterns ignore the app namespace (`*\Policies\*`), so they work for `App\` and anything else.
 */
enum Preset: string
{
    case Laravel = 'laravel';
    case Symfony = 'symfony';

    /** @return list<string> */
    public function entryPoints(): array
    {
        return match ($this) {
            self::Laravel => [
                '*\\Http\\Controllers\\*',  // routes
                '*\\Http\\Middleware\\*',   // the HTTP kernel and route definitions
                '*\\Http\\Kernel',
                '*\\Console\\Kernel',
                '*\\Console\\Commands\\*',  // discovered automatically
                '*\\Exceptions\\Handler',
                '*\\Providers\\*',          // listed in config/app.php or bootstrap/providers.php
                '*\\Policies\\*',           // Gate calls policy methods by ability name
                '*\\Listeners\\*',          // event discovery
                '*\\Observers\\*',
                '*\\View\\Components\\*',   // <x-component> tags in Blade
                '*\\Livewire\\*',
                '*\\Broadcasting\\*',       // routes/channels.php
                '*::scope*',                // query scopes: Post::published() calls scopePublished()
                '*::get*Attribute',         // accessors and mutators before Laravel 9
                '*::set*Attribute',
                '*::boot*',                 // trait boot methods: bootHasSlug()
                '*::initialize*',           // trait initializers: initializeHasSlug()
            ],
            self::Symfony => [
                '*\\Controller\\*',         // routes
                '*\\Command\\*',            // console commands
                '*\\EventSubscriber\\*',
                '*\\EventListener\\*',
                '*\\MessageHandler\\*',     // Messenger
                '*\\Twig\\*',               // Twig extensions and components
                '*\\Security\\*',           // voters, authenticators, user providers
                '*\\DataFixtures\\*',
                '*\\Kernel',
                'DoctrineMigrations\\*',
                '*\\Entity\\*::get*',       // entity accessors used by Twig, forms and the serializer
                '*\\Entity\\*::set*',
                '*\\Entity\\*::is*',
                '*\\Entity\\*::has*',
                '*\\Entity\\*::add*',
                '*\\Entity\\*::remove*',
            ],
        };
    }

    /**
     * The framework a composer.json requires, if any. Untrusted input: anything odd means no preset.
     */
    public static function detect(string $composerJson): ?self
    {
        $composer = json_decode($composerJson, true);
        $require = is_array($composer) && is_array($composer['require'] ?? null) ? $composer['require'] : [];

        return match (true) {
            isset($require['laravel/framework']) => self::Laravel,
            isset($require['symfony/framework-bundle']) => self::Symfony,
            default => null,
        };
    }
}
