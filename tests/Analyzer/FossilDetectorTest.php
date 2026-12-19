<?php

declare(strict_types=1);

namespace CodeArchaeology\Tests\Analyzer;

use CodeArchaeology\Analyzer\FossilDetector;
use CodeArchaeology\Model\Fossil;
use CodeArchaeology\Project\Config;
use CodeArchaeology\Project\Project;
use CodeArchaeology\Storage\Database;
use CodeArchaeology\Tests\Support\GitRepoBuilder;
use CodeArchaeology\Tests\Support\Scenarios;
use PHPUnit\Framework\TestCase;

final class FossilDetectorTest extends TestCase
{
    private string $repo;
    private Database $db;

    protected function setUp(): void
    {
        $this->repo = Scenarios::acme();
        $this->db = Scenarios::dig($this->repo, "<?php return ['entry_points' => ['*Controller']];");
    }

    protected function tearDown(): void
    {
        GitRepoBuilder::remove($this->repo);
    }

    public function testUnreferencedOldArtifactsAreHighConfidenceFossils(): void
    {
        // Money, Money::zero, Invoice::tax/discount are referenced; __construct is magic; HomeController is an entry point
        self::assertSame(
            [
                ['Acme\Legacy\FaxGateway', 'class', '2018-01-15T12:00:00Z', 'src/Legacy/FaxGateway.php', 5, 'high'],
                ['Acme\Legacy\FaxGateway::send', 'method', '2018-01-15T12:00:00Z', 'src/Legacy/FaxGateway.php', 7, 'high'],
                ['Acme\Shop\Cart', 'class', '2022-03-20T12:00:00Z', 'src/Shop/Cart.php', 7, 'high'],
                ['Acme\Shop\Cart::total', 'method', '2022-03-20T12:00:00Z', 'src/Shop/Cart.php', 9, 'high'],
                ['Acme\Billing\Invoice', 'class', '2024-05-30T12:00:00Z', 'src/Billing/Invoice.php', 7, 'high'],
                ['Acme\Billing\Invoice::total', 'method', '2024-05-30T12:00:00Z', 'src/Billing/Invoice.php', 9, 'high'],
            ],
            $this->fossils('2025-06-01'),
        );
    }

    public function testRecentlyChangedCodeIsNotAFossilYet(): void
    {
        self::assertSame(['Acme\Legacy\FaxGateway', 'Acme\Legacy\FaxGateway::send'], array_column($this->fossils('2019-06-01'), 0));
    }

    public function testReferencesFromInsideTheArtifactDoNotCount(): void
    {
        $this->ref('Acme\Legacy\FaxGateway::send', 'Acme\Legacy\FaxGateway', 'new');
        $this->ref('Acme\Legacy\FaxGateway::send', '::send', 'method');

        self::assertContains('Acme\Legacy\FaxGateway', array_column($this->fossils('2025-06-01'), 0));
        self::assertContains('Acme\Legacy\FaxGateway::send', array_column($this->fossils('2025-06-01'), 0));
    }

    public function testDynamicCallsAnywhereLowerConfidenceToMedium(): void
    {
        $this->ref(null, '*', 'dynamic');

        self::assertSame(['medium'], array_unique(array_column($this->fossils('2025-06-01'), 5)));
    }

    public function testTheNameInAStringLowersConfidenceToLow(): void
    {
        $this->ref(null, '*', 'dynamic');
        $this->ref('Acme\Shop\Cart::total', 'FaxGateway', 'string');
        $this->ref(null, 'acme\billing\invoice', 'string');

        $confidence = array_column($this->fossils('2025-06-01'), 5, 0);
        self::assertSame('low', $confidence['Acme\Legacy\FaxGateway']);
        self::assertSame('low', $confidence['Acme\Billing\Invoice']);
        self::assertSame('medium', $confidence['Acme\Shop\Cart']);
    }

    /** @return list<array{string, string, string, string, int, string}> */
    private function fossils(string $now): array
    {
        $detector = new FossilDetector($this->db, Config::load(new Project($this->repo)), new \DateTimeImmutable($now));

        return array_map(
            static fn (Fossil $f): array => [$f->artifact->fqn, $f->artifact->kind->value, $f->lastChangedAt, $f->artifact->path, $f->artifact->startLine, $f->confidence->value],
            $detector->detect(),
        );
    }

    private function ref(?string $from, string $to, string $kind): void
    {
        $this->db->pdo->prepare('INSERT INTO artifact_references (from_artifact_id, to_fqn, kind) VALUES ((SELECT id FROM artifacts WHERE fqn = ?), ?, ?)')
            ->execute([$from, $to, $kind]);
    }
}
