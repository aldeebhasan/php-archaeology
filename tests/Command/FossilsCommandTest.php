<?php

declare(strict_types=1);

namespace CodeArchaeology\Tests\Command;

use CodeArchaeology\Command\FossilsCommand;
use CodeArchaeology\Project\ProjectLocator;
use CodeArchaeology\Tests\Support\GitRepoBuilder;
use CodeArchaeology\Tests\Support\Scenarios;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Tester\CommandTester;

final class FossilsCommandTest extends TestCase
{
    private string $repo;
    private string $cwd;
    private CommandTester $tester;

    protected function setUp(): void
    {
        $this->repo = Scenarios::acme();
        $this->cwd = (string) getcwd();
    }

    protected function tearDown(): void
    {
        chdir($this->cwd);
        GitRepoBuilder::remove($this->repo);
    }

    public function testListsAcmeFossils(): void
    {
        Scenarios::dig($this->repo, "<?php return ['entry_points' => ['*Controller']];");

        self::assertSame(self::SNAPSHOT, $this->fossils(['--limit' => '4']));
    }

    public function testMinimumConfidence(): void
    {
        $db = Scenarios::dig($this->repo, "<?php return ['entry_points' => ['*Controller']];");
        $db->pdo->exec("INSERT INTO artifact_references (to_fqn, kind) VALUES ('*', 'dynamic')");

        // `new $class` makes classes medium; the three methods stay high
        self::assertStringContainsString('3 fossils.', $this->fossils(['--confidence' => 'high']));
        self::assertStringContainsString('6 fossils.', $this->fossils(['--confidence' => 'medium']));
    }

    public function testJsonListsEveryFossilIgnoringTheTableLimit(): void
    {
        Scenarios::dig($this->repo, "<?php return ['entry_points' => ['*Controller']];");

        $fossils = json_decode($this->fossils(['--format' => 'json', '--limit' => '1']), true, flags: JSON_THROW_ON_ERROR);

        self::assertIsArray($fossils);
        self::assertCount(6, $fossils);
        self::assertSame(
            ['fqn' => 'Acme\Legacy\FaxGateway', 'kind' => 'class', 'last_changed' => '2018-01-15', 'confidence' => 'high', 'path' => 'src/Legacy/FaxGateway.php', 'line' => 5, 'end_line' => 11],
            $fossils[0],
        );
    }

    public function testFailAboveFailsTheRunForCi(): void
    {
        Scenarios::dig($this->repo, "<?php return ['entry_points' => ['*Controller']];");

        self::assertSame(0, $this->exitCode(['--fail-above' => '6']));
        self::assertSame(1, $this->exitCode(['--fail-above' => '5', '--format' => 'json']));
        self::assertStringContainsString('6 fossils with low confidence or better, more than the allowed 5.', $this->tester->getErrorOutput());
        self::assertIsArray(json_decode($this->tester->getDisplay(), true), 'stdout stays valid JSON');
    }

    public function testBaselineHidesKnownFossilsSoCiFailsOnlyOnNewOnes(): void
    {
        Scenarios::dig($this->repo, "<?php return ['entry_points' => ['*Controller']];");

        self::assertStringContainsString('Wrote 6 fossils to', $this->fossils(['--generate-baseline' => null]));
        $file = $this->repo . '/archaeology-baseline.json';
        $baseline = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($baseline);
        self::assertSame('Acme\Billing\Invoice', $baseline['fossils'][0]);

        // everything known: nothing to show, and the gate passes
        self::assertSame(0, $this->exitCode(['--baseline' => null, '--fail-above' => '0']));
        self::assertStringContainsString('No fossils with low confidence or better.', $this->tester->getDisplay());
        self::assertStringContainsString('Hiding 6 known fossils listed in archaeology-baseline.json.', $this->tester->getErrorOutput());

        // FaxGateway was never accepted, and one entry is gone from the code: the new fossil fails the gate
        $baseline['fossils'] = [...array_values(array_diff($baseline['fossils'], ['Acme\Legacy\FaxGateway'])), 'Acme\Gone'];
        file_put_contents($file, json_encode($baseline));
        self::assertSame(1, $this->exitCode(['--baseline' => null, '--fail-above' => '0', '--format' => 'json']));
        self::assertSame(['Acme\Legacy\FaxGateway'], array_column((array) json_decode($this->tester->getDisplay(), true), 'fqn'));
        self::assertStringContainsString('1 baseline entries are no longer fossils', $this->tester->getErrorOutput());
    }

    public function testBaselineFileIsValidated(): void
    {
        Scenarios::dig($this->repo);
        file_put_contents($this->repo . '/custom.json', '{"fossils": "all of them"}');

        $this->expectExceptionMessage('custom.json is not a baseline');
        $this->fossils(['--baseline' => 'custom.json']);
    }

    public function testRejectsBadOptions(): void
    {
        Scenarios::dig($this->repo);

        $this->expectException(InvalidOptionException::class);
        $this->expectExceptionMessage('--confidence must be high, medium or low.');
        $this->fossils(['--confidence' => 'sure']);
    }

    public function testNeedsAFinishedDig(): void
    {
        file_put_contents($this->repo . '/composer.json', '{}');

        $this->expectExceptionMessage('No finished dig yet. Run `vendor/bin/archaeo excavate` first.');
        $this->fossils([]);
    }

    /** @param array<string, ?string> $options */
    private function fossils(array $options): string
    {
        $this->exitCode($options);

        return $this->tester->getDisplay();
    }

    /** @param array<string, ?string> $options */
    private function exitCode(array $options): int
    {
        chdir($this->repo);
        $this->tester = new CommandTester(new FossilsCommand(null, new ProjectLocator(), new \DateTimeImmutable('2025-06-01')));

        return $this->tester->execute($options, ['capture_stderr_separately' => true]);
    }

    private const SNAPSHOT = <<<'TXT'
         ------------------------------ -------- -------------- ------------ ----------------------------- 
          Artifact                       Kind     Last changed   Confidence   Location                     
         ------------------------------ -------- -------------- ------------ ----------------------------- 
          Acme\Legacy\FaxGateway         class    2018-01-15     high         src/Legacy/FaxGateway.php:5  
          Acme\Legacy\FaxGateway::send   method   2018-01-15     high         src/Legacy/FaxGateway.php:7  
          Acme\Shop\Cart                 class    2022-03-20     high         src/Shop/Cart.php:7          
          Acme\Shop\Cart::total          method   2022-03-20     high         src/Shop/Cart.php:9          
         ------------------------------ -------- -------------- ------------ ----------------------------- 

        Showing the 4 oldest of 6 fossils. Use --limit to see more.

        TXT;
}
