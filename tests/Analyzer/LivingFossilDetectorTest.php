<?php

declare(strict_types=1);

namespace CodeArchaeology\Tests\Analyzer;

use CodeArchaeology\Analyzer\LivingFossilDetector;
use CodeArchaeology\Model\Artifact;
use CodeArchaeology\Project\Config;
use CodeArchaeology\Project\Project;
use CodeArchaeology\Storage\Database;
use CodeArchaeology\Tests\Support\GitRepoBuilder;
use CodeArchaeology\Tests\Support\Scenarios;
use PHPUnit\Framework\TestCase;

final class LivingFossilDetectorTest extends TestCase
{
    private string $repo;
    private Database $db;

    protected function setUp(): void
    {
        $this->repo = Scenarios::acme();
        $this->db = Scenarios::dig($this->repo);
    }

    protected function tearDown(): void
    {
        GitRepoBuilder::remove($this->repo);
    }

    public function testOldUntouchedHeavilyUsedClassIsALivingFossil(): void
    {
        // Money: born 2018, unchanged since, 8 refs from other classes; nothing else has 5
        self::assertSame(['Acme\Support\Money'], $this->livingFossils('2025-06-01'));
    }

    public function testEachRuleMustHold(): void
    {
        self::assertSame([], $this->livingFossils('2020-06-01'), 'born less than 3 years before');
        self::assertSame([], $this->livingFossils('2025-06-01', "<?php return ['living_fossil_min_refs' => 9];"), 'too few refs');
        self::assertSame([], $this->livingFossils('2025-06-01', "<?php return ['fossil_min_age_days' => 3000];"), 'changed too recently');
    }

    /** @return list<string> */
    private function livingFossils(string $now, ?string $config = null): array
    {
        if ($config !== null) {
            file_put_contents($this->repo . '/archaeology.php', $config);
        }
        $detector = new LivingFossilDetector($this->db, Config::load(new Project($this->repo)), new \DateTimeImmutable($now));

        return array_map(static fn (Artifact $a): string => $a->fqn, $detector->detect());
    }
}
