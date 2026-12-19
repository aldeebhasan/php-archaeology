<?php

declare(strict_types=1);

namespace CodeArchaeology\Tests\Web;

use CodeArchaeology\Tests\Support\GitRepoBuilder;
use CodeArchaeology\Tests\Support\Scenarios;
use CodeArchaeology\Web\AgeMapData;
use PHPUnit\Framework\TestCase;

final class AgeMapDataTest extends TestCase
{
    private string $repo;

    protected function setUp(): void
    {
        $this->repo = Scenarios::acme();
    }

    protected function tearDown(): void
    {
        GitRepoBuilder::remove($this->repo);
    }

    public function testBuildsAFolderTreeOfFilesWithTheirAge(): void
    {
        $db = Scenarios::dig($this->repo);

        $tree = AgeMapData::tree($db->pdo, new \DateTimeImmutable('2025-01-15T12:00:00Z'));

        self::assertSame(
            ['src' => ['Billing' => ['Invoice.php'], 'Http' => ['Controllers' => ['HomeController.php']], 'Legacy' => ['FaxGateway.php'], 'Shop' => ['Cart.php'], 'Support' => ['Money.php']]],
            self::shape($tree),
        );
        // every line of Money.php is from 2018-01-15 12:00, exactly 7 years (two leap days) before
        self::assertSame(
            ['name' => 'Money.php', 'path' => 'src/Support/Money.php', 'lines' => 15, 'change_count' => 1, 'avg_age_days' => 2557.0, 'born_at' => '2018-01-15T12:00:00Z'],
            $tree['children'][0]['children'][4]['children'][0],
        );
    }

    /**
     * Folder names => children, files as plain names.
     *
     * @param array<string, mixed> $node
     * @return array<int|string, mixed>
     */
    private static function shape(array $node): array
    {
        $shape = [];
        foreach ($node['children'] as $child) {
            if (isset($child['children'])) {
                $shape[$child['name']] = self::shape($child);
            } else {
                $shape[] = $child['name'];
            }
        }

        return $shape;
    }
}
