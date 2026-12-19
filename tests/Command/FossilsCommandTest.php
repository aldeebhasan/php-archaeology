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

    /** @param array<string, string> $options */
    private function fossils(array $options): string
    {
        chdir($this->repo);
        $tester = new CommandTester(new FossilsCommand(null, new ProjectLocator(), new \DateTimeImmutable('2025-06-01')));
        $tester->execute($options);

        return $tester->getDisplay();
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
