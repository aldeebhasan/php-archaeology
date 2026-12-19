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

        // 5 classes + 8 methods; dated by CarbonDater
        self::assertSame(13, $this->rows($pdo, 'artifacts'));
        self::assertSame(0, (int) $this->query($pdo, 'SELECT COUNT(*) FROM artifacts WHERE born_at IS NULL')->fetchColumn());
        self::assertSame(
            ['2018-01-15T12:00:00Z', '2018-01-15T12:00:00Z', 1],
            $this->query($pdo, "SELECT born_at, last_changed_at, author_count FROM artifacts WHERE fqn = 'Acme\\Legacy\\FaxGateway'")->fetch(\PDO::FETCH_NUM),
        );

        // references point back at the artifact they sit in
        $inbound = $pdo->prepare("SELECT COUNT(*) FROM artifact_references r JOIN artifacts a ON a.id = r.from_artifact_id
            WHERE r.to_fqn = ? AND a.fqn NOT LIKE ? || '%'");
        $count = static function (string $fqn) use ($inbound): int {
            $inbound->execute([$fqn, $fqn]);

            return (int) $inbound->fetchColumn();
        };
        self::assertSame(8, $count('Acme\Support\Money'));
        self::assertSame(0, $count('Acme\Legacy\FaxGateway'));

        // composer.json is untracked, so the working tree differs from HEAD
        self::assertStringContainsString('uncommitted', $display);
        self::assertMatchesRegularExpression('/5 files, 13 artifacts, 6 commits, 0 skipped in [\d.]+s/', $display);
    }

    public function testSkipsFilesThatDoNotParse(): void
    {
        $broken = GitRepoBuilder::create()
            ->commit('2020-01-01', 'Alice <alice@acme.test>', [
                'composer.json' => '{}',
                'src/Good.php' => "<?php\nclass Good {}\n",
                'src/Broken.php' => "<?php\nclass {\n",
            ], 'Mixed')
            ->build();
        chdir($broken);

        try {
            $display = $this->excavate();
            $pdo = new \PDO('sqlite:' . $broken . '/.archaeology/dig.sqlite');

            self::assertSame(['src/Good.php'], $this->query($pdo, 'SELECT path FROM files')->fetchAll(\PDO::FETCH_COLUMN));
            self::assertSame(['Good'], $this->query($pdo, 'SELECT fqn FROM artifacts')->fetchAll(\PDO::FETCH_COLUMN));
            self::assertStringContainsString('Skipped src/Broken.php', $display);
            self::assertStringContainsString('1 skipped', $display);
        } finally {
            chdir($this->repo);
            GitRepoBuilder::remove($broken);
        }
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
