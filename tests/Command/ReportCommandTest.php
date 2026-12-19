<?php

declare(strict_types=1);

namespace CodeArchaeology\Tests\Command;

use CodeArchaeology\Command\ReportCommand;
use CodeArchaeology\Project\ProjectLocator;
use CodeArchaeology\Tests\Support\GitRepoBuilder;
use CodeArchaeology\Tests\Support\Scenarios;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class ReportCommandTest extends TestCase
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

    public function testReportsOnAcme(): void
    {
        $db = Scenarios::dig($this->repo, "<?php return ['entry_points' => ['*Controller']];");
        $db->pdo->exec("UPDATE digs SET finished_at = '2025-05-31T09:00:00Z'");
        file_put_contents($this->repo . '/composer.json', '{"name": "acme/shop"}');

        self::assertSame(self::SNAPSHOT, $this->report());
    }

    public function testJsonHasTheSameFacts(): void
    {
        $db = Scenarios::dig($this->repo, "<?php return ['entry_points' => ['*Controller']];");
        $db->pdo->exec("UPDATE digs SET finished_at = '2025-05-31T09:00:00Z'");
        file_put_contents($this->repo . '/composer.json', '{"name": "acme/shop"}');

        $report = json_decode($this->report(['--format' => 'json']), true, flags: JSON_THROW_ON_ERROR);

        self::assertIsArray($report);
        self::assertSame(['project', 'dug_at', 'artifacts', 'oldest', 'fossils', 'living_fossils', 'erosion_zones'], array_keys($report));
        self::assertSame(['acme/shop', '2025-05-31T09:00:00Z', 13], [$report['project'], $report['dug_at'], $report['artifacts']]);
        self::assertSame(['fqn' => 'Acme\Legacy\FaxGateway', 'kind' => 'class', 'born' => '2018-01-15', 'path' => 'src/Legacy/FaxGateway.php', 'line' => 5], $report['oldest'][0]);
        self::assertSame(['total' => 6, 'high' => 6, 'medium' => 0, 'low' => 0], $report['fossils']);
        self::assertSame([['fqn' => 'Acme\Support\Money', 'kind' => 'class', 'path' => 'src/Support/Money.php', 'line' => 5]], $report['living_fossils']);
        self::assertSame([['path' => 'src/Billing/Invoice.php', 'changes' => 4]], $report['erosion_zones']);
    }

    public function testRejectsAnUnknownFormat(): void
    {
        Scenarios::dig($this->repo);

        $this->expectExceptionMessage('--format must be text or json.');
        $this->report(['--format' => 'xml']);
    }

    public function testFallsBackToTheFolderName(): void
    {
        Scenarios::dig($this->repo);
        file_put_contents($this->repo . '/composer.json', '{"name": 42}');

        self::assertStringContainsString('Expedition report: ' . basename($this->repo), $this->report());
    }

    /** @param array<string, string> $options */
    private function report(array $options = []): string
    {
        chdir($this->repo);
        $tester = new CommandTester(new ReportCommand(null, new ProjectLocator(), new \DateTimeImmutable('2025-06-01')));
        $tester->execute($options);

        return $tester->getDisplay();
    }

    private const SNAPSHOT = <<<'TXT'

        Expedition report: acme/shop
        ============================

        A summary of the last dig: how old the code is, what looks dead, and where it keeps changing.

        Dug on:                2025-05-31
        Artifacts found:       13
        Oldest artifact:       Acme\Legacy\FaxGateway  (born 2018-01-15)
        Fossils:               6 (6 high, 0 medium, 0 low)
        Living fossils:        1
        Top erosion zone:      src/Billing/Invoice.php  (4 changes)

        Oldest artifacts
        ----------------

        The 10 classes, methods and functions born first, dated by their oldest line still in HEAD.

         --------------------------------------------- -------- ------------ ------------------------------------------- 
          Artifact                                      Kind     Born         Location                                   
         --------------------------------------------- -------- ------------ ------------------------------------------- 
          Acme\Legacy\FaxGateway                        class    2018-01-15   src/Legacy/FaxGateway.php:5                
          Acme\Legacy\FaxGateway::send                  method   2018-01-15   src/Legacy/FaxGateway.php:7                
          Acme\Support\Money                            class    2018-01-15   src/Support/Money.php:5                    
          Acme\Support\Money::__construct               method   2018-01-15   src/Support/Money.php:7                    
          Acme\Support\Money::zero                      method   2018-01-15   src/Support/Money.php:11                   
          Acme\Billing\Invoice                          class    2019-06-10   src/Billing/Invoice.php:7                  
          Acme\Billing\Invoice::total                   method   2019-06-10   src/Billing/Invoice.php:9                  
          Acme\Billing\Invoice::tax                     method   2020-09-01   src/Billing/Invoice.php:14                 
          Acme\Http\Controllers\HomeController          class    2022-03-20   src/Http/Controllers/HomeController.php:5  
          Acme\Http\Controllers\HomeController::index   method   2022-03-20   src/Http/Controllers/HomeController.php:7  
         --------------------------------------------- -------- ------------ ------------------------------------------- 

        Erosion zones
        -------------

        The files changed most often (top 10% by commits). Code that keeps changing is often fragile or does too much.

         ------------------------- --------- 
          File                      Changes  
         ------------------------- --------- 
          src/Billing/Invoice.php   4        
         ------------------------- --------- 


        TXT;
}
