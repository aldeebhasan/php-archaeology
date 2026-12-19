<?php

declare(strict_types=1);

namespace CodeArchaeology\Tests\Analyzer;

use CodeArchaeology\Analyzer\CarbonDater;
use CodeArchaeology\Command\ExcavateCommand;
use CodeArchaeology\Storage\Database;
use CodeArchaeology\Tests\Support\GitRepoBuilder;
use CodeArchaeology\Tests\Support\Scenarios;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class CarbonDaterTest extends TestCase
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

    public function testDatesArtifactsFromTheirLines(): void
    {
        $db = $this->digWithArtifacts();

        (new CarbonDater($db))->date();

        $statement = $db->pdo->query("SELECT fqn, born_at, last_changed_at, author_count FROM artifacts
            WHERE fqn IN ('Acme\\Billing\\Invoice', 'Acme\\Billing\\Invoice::total', 'Acme\\Support\\Money') ORDER BY fqn");
        self::assertNotFalse($statement);
        self::assertSame(
            [
                ['Acme\Billing\Invoice', '2019-06-10T12:00:00Z', '2024-05-30T12:00:00Z', 3],
                // the method's body changed five years after the class was born
                ['Acme\Billing\Invoice::total', '2019-06-10T12:00:00Z', '2024-05-30T12:00:00Z', 2],
                ['Acme\Support\Money', '2018-01-15T12:00:00Z', '2018-01-15T12:00:00Z', 1],
            ],
            $statement->fetchAll(\PDO::FETCH_NUM),
        );
    }

    /** A full dig, with the dates cleared so only CarbonDater can set them. */
    private function digWithArtifacts(): Database
    {
        file_put_contents($this->repo . '/composer.json', '{}');
        $cwd = (string) getcwd();
        chdir($this->repo);
        try {
            (new CommandTester(new ExcavateCommand()))->execute([]);
        } finally {
            chdir($cwd);
        }

        $db = Database::open($this->repo . '/.archaeology/dig.sqlite');
        $db->pdo->exec('UPDATE artifacts SET born_at = NULL, last_changed_at = NULL, author_count = NULL');

        return $db;
    }
}
