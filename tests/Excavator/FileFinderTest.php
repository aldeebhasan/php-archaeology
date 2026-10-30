<?php

declare(strict_types=1);

namespace CodeArchaeology\Tests\Excavator;

use CodeArchaeology\Excavator\FileFinder;
use CodeArchaeology\Tests\Support\GitRepoBuilder;
use CodeArchaeology\Tests\Support\Scenarios;
use PHPUnit\Framework\TestCase;

final class FileFinderTest extends TestCase
{
    private const FILES = [
        'README.md',
        'composer.php',
        'src/A.php',
        'src/View.blade.PHP',
        'src/notes.txt',
        'src/Legacy/Old.php',
        'src/Legacy/Deep/Older.php',
        'src/Module/Legacy/X.php',
        'srcs/B.php',
        'vendor/x.php',
        'vendors/y.php',
        'tests/fixtures/F.php',
        'tests/UnitTest.php',
    ];

    public function testPrefixMatchesOnSegmentBoundaries(): void
    {
        self::assertSame(
            ['src/A.php', 'src/View.blade.PHP', 'src/Legacy/Old.php', 'src/Legacy/Deep/Older.php', 'src/Module/Legacy/X.php'],
            $this->filter(['src'], []),
        );
        self::assertSame(['vendors/y.php'], $this->filter(['vendor', 'vendors'], ['vendor']));
    }

    public function testTrailingSlashAndDotPrefixAreIgnored(): void
    {
        self::assertSame(['srcs/B.php'], $this->filter(['./srcs/'], []));
    }

    public function testRootEntryDigsEverything(): void
    {
        self::assertCount(11, $this->filter(['.'], []));
    }

    public function testNestedExclude(): void
    {
        self::assertSame(
            ['src/A.php', 'src/View.blade.PHP', 'src/Module/Legacy/X.php'],
            $this->filter(['src'], ['src/Legacy']),
        );
    }

    public function testWildcardMatchesPathsAndFoldersBelowThem(): void
    {
        self::assertSame(['src/A.php', 'src/View.blade.PHP'], $this->filter(['src'], ['*/Legacy']));
        self::assertSame(['tests/fixtures/F.php'], $this->filter(['tests'], ['*Test.php']));
        self::assertSame(['src/Legacy/Old.php', 'src/Legacy/Deep/Older.php', 'src/Module/Legacy/X.php'], $this->filter(['src/*Legacy'], []));
    }

    public function testFindsAcmeFilesAtHead(): void
    {
        $repo = Scenarios::acme();

        try {
            $files = (new FileFinder($repo, ['src', 'vendor'], ['vendor']))->find();
        } finally {
            GitRepoBuilder::remove($repo);
        }

        self::assertSame([
            'src/Billing/Invoice.php',
            'src/Http/Controllers/HomeController.php',
            'src/Legacy/FaxGateway.php',
            'src/Shop/Cart.php',
            'src/Support/Money.php',
        ], $files);
    }

    /**
     * @param list<string> $paths
     * @param list<string> $exclude
     * @return list<string>
     */
    private function filter(array $paths, array $exclude): array
    {
        return (new FileFinder('/unused', $paths, $exclude))->filter(self::FILES);
    }
}
