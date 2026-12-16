<?php

declare(strict_types=1);

namespace CodeArchaeology\Tests\Command;

use CodeArchaeology\Command\ExcavateCommand;
use CodeArchaeology\Tests\Support\GitRepoBuilder;
use CodeArchaeology\Tests\Support\Scenarios;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Process\Process;

final class ExcavateCommandTest extends TestCase
{
    private string $repo;
    private string $cwd;

    protected function setUp(): void
    {
        $this->repo = Scenarios::acme();
        file_put_contents($this->repo . '/composer.json', '{}');

        // BaseCommand locates the project from the cwd
        $this->cwd = (string) getcwd();
        chdir($this->repo);
    }

    protected function tearDown(): void
    {
        chdir($this->cwd);
        GitRepoBuilder::remove($this->repo);
    }

    public function testDigsAcme(): void
    {
        $display = $this->excavate();
        $pdo = new \PDO('sqlite:' . $this->repo . '/.archaeology/dig.sqlite');

        self::assertSame(6, $this->rows($pdo, 'commits'));
        self::assertSame(
            [
                'src/Billing/Invoice.php' => 4,
                'src/Http/Controllers/HomeController.php' => 1,
                'src/Legacy/FaxGateway.php' => 1,
                'src/Shop/Cart.php' => 1,
                'src/Support/Money.php' => 1,
            ],
            $this->query($pdo, 'SELECT path, change_count FROM files ORDER BY path')->fetchAll(\PDO::FETCH_KEY_PAIR),
        );
        self::assertSame(
            (int) $this->query($pdo, 'SELECT SUM(line_count) FROM files')->fetchColumn(),
            $this->rows($pdo, 'line_ages'),
        );
        self::assertSame(
            '2024-05-30T12:00:00Z',
            $this->query($pdo, "SELECT c.committed_at FROM line_ages l JOIN files f ON f.id = l.file_id JOIN commits c ON c.id = l.commit_id
                WHERE f.path = 'src/Billing/Invoice.php' AND l.line_number = 11")->fetchColumn(),
        );

        $head = trim((new Process(['git', 'rev-parse', 'HEAD'], $this->repo))->mustRun()->getOutput());
        self::assertSame([[$head, 'finished']], $this->query($pdo, 'SELECT head_commit, status FROM digs')->fetchAll(\PDO::FETCH_NUM));

        // composer.json is untracked, so the working tree differs from HEAD
        self::assertStringContainsString('uncommitted', $display);
        self::assertStringContainsString('5 files', $display);
    }

    public function testDiggingAgainRebuildsAndKeepsDigHistory(): void
    {
        $this->excavate();
        $this->excavate();
        $pdo = new \PDO('sqlite:' . $this->repo . '/.archaeology/dig.sqlite');

        self::assertSame(6, $this->rows($pdo, 'commits'));
        self::assertSame(5, $this->rows($pdo, 'files'));
        self::assertSame(2, $this->rows($pdo, 'digs'));
    }

    private function excavate(): string
    {
        $tester = new CommandTester(new ExcavateCommand());
        $tester->execute([]);
        $tester->assertCommandIsSuccessful();

        return $tester->getDisplay();
    }

    private function rows(\PDO $pdo, string $table): int
    {
        return (int) $this->query($pdo, "SELECT COUNT(*) FROM {$table}")->fetchColumn();
    }

    private function query(\PDO $pdo, string $sql): \PDOStatement
    {
        $statement = $pdo->query($sql);
        self::assertNotFalse($statement);

        return $statement;
    }
}
