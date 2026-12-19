<?php

declare(strict_types=1);

namespace CodeArchaeology\Tests\Web;

use CodeArchaeology\Project\Config;
use CodeArchaeology\Project\Project;
use CodeArchaeology\Storage\Database;
use CodeArchaeology\Tests\Support\GitRepoBuilder;
use CodeArchaeology\Tests\Support\Scenarios;
use CodeArchaeology\Web\FossilsData;
use PHPUnit\Framework\TestCase;

final class FossilsDataTest extends TestCase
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

    public function testListsFossilsAndLivingFossilsFromAReadOnlyDig(): void
    {
        Scenarios::dig($this->repo, "<?php return ['entry_points' => ['*Controller']];");

        $data = FossilsData::build(
            Database::openReadOnly($this->repo . '/.archaeology/dig.sqlite'),
            Config::load(new Project($this->repo)),
            new \DateTimeImmutable('2025-06-01'),
        );

        self::assertCount(6, $data['fossils']);
        self::assertSame(
            ['fqn' => 'Acme\Legacy\FaxGateway', 'kind' => 'class', 'last_changed' => '2018-01-15', 'confidence' => 'high', 'path' => 'src/Legacy/FaxGateway.php', 'line' => 5, 'end_line' => 11],
            $data['fossils'][0],
        );
        self::assertSame([['fqn' => 'Acme\Support\Money', 'kind' => 'class', 'path' => 'src/Support/Money.php', 'line' => 5]], $data['living']);
    }
}
