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

    public function testDynamicClassUseLowersClassesAndFunctionsOnly(): void
    {
        $this->ref(null, '*', 'dynamic'); // new $class

        $confidence = array_column($this->fossils('2025-06-01'), 5, 0);
        self::assertSame('medium', $confidence['Acme\Legacy\FaxGateway']);
        self::assertSame('high', $confidence['Acme\Legacy\FaxGateway::send']);
    }

    public function testDynamicMethodCallsLowerOnlyTheMethodsOfTheirOwnClass(): void
    {
        $this->ref('Acme\Legacy\FaxGateway::send', '*::', 'dynamic'); // $this->$method()
        $this->ref('Acme\Shop\Cart', '*()', 'dynamic'); // $callback()

        $confidence = array_column($this->fossils('2025-06-01'), 5, 0);
        self::assertSame('medium', $confidence['Acme\Legacy\FaxGateway::send']);
        self::assertSame('medium', $confidence['Acme\Shop\Cart::total']);
        self::assertSame('high', $confidence['Acme\Legacy\FaxGateway']);
        self::assertSame('high', $confidence['Acme\Billing\Invoice::total']);
    }

    public function testOnlyAQualifiedNameInAStringLowersConfidenceToLow(): void
    {
        $this->ref(null, 'FaxGateway', 'string');
        $this->ref(null, 'Invoice::total', 'string');
        $this->ref(null, 'total', 'string'); // too common to point at Cart::total
        $this->ref(null, 'acme\shop\cart', 'string'); // strings name classes in their real case

        $confidence = array_column($this->fossils('2025-06-01'), 5, 0);
        self::assertSame('low', $confidence['Acme\Legacy\FaxGateway']);
        self::assertSame('low', $confidence['Acme\Billing\Invoice::total']);
        self::assertSame('high', $confidence['Acme\Shop\Cart::total']);
        self::assertSame('high', $confidence['Acme\Shop\Cart']);
    }

    public function testNonPrivateMethodsOfClassesWithAnOutsideAncestorMayBeHooks(): void
    {
        $repo = GitRepoBuilder::create()
            ->commit('2019-01-01', 'Alice <alice@acme.test>', [
                'src/Job.php' => "<?php\nclass Job extends Vendor\\Queue\\Job\n{\n    public function handle() {}\n    protected function hook() {}\n    private function unused() {}\n}\n",
                'src/Child.php' => "<?php\nclass Child extends Job\n{\n    public function extra() {}\n}\n",
                'src/Searchy.php' => "<?php\ntrait Searchy\n{\n    use Vendor\\Scout\\Searchable;\n    public function searchableAs() {}\n}\n",
            ], 'Jobs')
            ->build();
        try {
            $detector = new FossilDetector(Scenarios::dig($repo), Config::load(new Project($repo)), new \DateTimeImmutable('2025-06-01'));

            self::assertSame(
                // Child extends Job, so Job is used; handle, hook, extra and searchableAs (from an outside trait) may be hooks
                ['Child', 'Job::unused', 'Searchy'],
                array_map(static fn (Fossil $f): string => $f->artifact->fqn, $detector->detect()),
            );
        } finally {
            GitRepoBuilder::remove($repo);
        }
    }

    public function testADistinctiveMethodNameInAStringLowersConfidence(): void
    {
        $repo = GitRepoBuilder::create()
            ->commit('2019-01-01', 'Alice <alice@acme.test>', [
                'src/Mailer.php' => "<?php\nclass Mailer\n{\n    public function sendFaxNow() {}\n    public function send() {}\n}\n",
                'src/routes.php' => "<?php\n\$actions = ['sendFaxNow', 'send'];\n",
            ], 'Mailer')
            ->build();
        try {
            $detector = new FossilDetector(Scenarios::dig($repo, "<?php return ['paths' => ['src']];"), Config::load(new Project($repo)), new \DateTimeImmutable('2025-06-01'));

            self::assertSame(
                ['Mailer' => 'high', 'Mailer::send' => 'high', 'Mailer::sendFaxNow' => 'low'],
                array_column(array_map(static fn (Fossil $f): array => [$f->artifact->fqn, $f->confidence->value], $detector->detect()), 1, 0),
            );
        } finally {
            GitRepoBuilder::remove($repo);
        }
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
