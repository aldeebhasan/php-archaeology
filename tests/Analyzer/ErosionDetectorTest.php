<?php

declare(strict_types=1);

namespace CodeArchaeology\Tests\Analyzer;

use CodeArchaeology\Analyzer\ErosionDetector;
use CodeArchaeology\Project\Config;
use CodeArchaeology\Project\Project;
use CodeArchaeology\Tests\Support\GitRepoBuilder;
use CodeArchaeology\Tests\Support\Scenarios;
use PHPUnit\Framework\TestCase;

final class ErosionDetectorTest extends TestCase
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

    public function testTheMostChangedFileIsTheTopErosionZone(): void
    {
        // 5 files: ceil(5 * 10%) = 1
        self::assertSame(['src/Billing/Invoice.php' => 4], $this->zones('<?php return [];'));
    }

    public function testTopPercentRoundsUpAndTiesGoByPath(): void
    {
        // ceil(5 * 50%) = 3
        self::assertSame(
            ['src/Billing/Invoice.php' => 4, 'src/Http/Controllers/HomeController.php' => 1, 'src/Legacy/FaxGateway.php' => 1],
            $this->zones("<?php return ['erosion_top_percent' => 50];"),
        );
    }

    /** @return array<string, int> */
    private function zones(string $config): array
    {
        $db = Scenarios::dig($this->repo, $config);

        return (new ErosionDetector($db, Config::load(new Project($this->repo))))->detect();
    }
}
