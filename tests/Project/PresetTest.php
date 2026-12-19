<?php

declare(strict_types=1);

namespace CodeArchaeology\Tests\Project;

use CodeArchaeology\Project\Preset;
use PHPUnit\Framework\TestCase;

final class PresetTest extends TestCase
{
    public function testLaravelPatternsMatchConventionsAndNothingElse(): void
    {
        $matches = self::matcher(Preset::Laravel);

        self::assertTrue($matches('App\Policies\PostPolicy::update'));
        self::assertTrue($matches('Domain\Billing\Http\Controllers\InvoiceController'));
        self::assertTrue($matches('App\Models\Post::scopePublished'));
        self::assertTrue($matches('App\Models\Post::getTitleAttribute'));
        self::assertTrue($matches('App\Models\Concerns\HasSlug::bootHasSlug'));
        self::assertFalse($matches('App\Models\Post::publish'));
        self::assertFalse($matches('App\Services\PolicyChecker'));
    }

    public function testSymfonyPatternsMatchConventionsAndNothingElse(): void
    {
        $matches = self::matcher(Preset::Symfony);

        self::assertTrue($matches('App\Controller\BlogController::index'));
        self::assertTrue($matches('App\Entity\User::getEmail'));
        self::assertTrue($matches('DoctrineMigrations\Version20240101000000'));
        self::assertFalse($matches('App\Entity\User::normalizeEmail'));
        self::assertFalse($matches('App\Service\Mailer'));
    }

    public function testDetectsTheFrameworkFromComposerJson(): void
    {
        self::assertSame(Preset::Laravel, Preset::detect('{"require": {"php": "^8.2", "laravel/framework": "^11.0"}}'));
        self::assertSame(Preset::Symfony, Preset::detect('{"require": {"symfony/framework-bundle": "7.1.*"}}'));
        self::assertNull(Preset::detect('{"require": {"symfony/console": "^7.0"}}'));
        self::assertNull(Preset::detect('{"require": "laravel/framework"}'));
        self::assertNull(Preset::detect('not json'));
    }

    /** @return \Closure(string): bool the same matching FossilDetector uses (D12) */
    private static function matcher(Preset $preset): \Closure
    {
        return static function (string $fqn) use ($preset): bool {
            foreach ($preset->entryPoints() as $pattern) {
                if (fnmatch($pattern, $fqn, FNM_NOESCAPE)) {
                    return true;
                }
            }

            return false;
        };
    }
}
