<?php

declare(strict_types=1);

namespace CodeArchaeology\Tests\Storage;

use CodeArchaeology\Storage\Database;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class DatabaseTest extends TestCase
{
    private string $tmp;
    private string $path;

    protected function setUp(): void
    {
        $this->tmp = (string) realpath(sys_get_temp_dir()) . '/archaeo-' . bin2hex(random_bytes(4));
        $this->path = $this->tmp . '/.archaeology/dig.sqlite';
    }

    protected function tearDown(): void
    {
        (new Process(['rm', '-rf', $this->tmp]))->run();
    }

    public function testFreshDatabaseIsMigratedToTheLatestVersion(): void
    {
        $db = Database::open($this->path);

        self::assertFileExists($this->path);
        self::assertSame(2, $this->scalar($db, 'PRAGMA user_version'));
        self::assertSame(1, $this->scalar($db, 'PRAGMA foreign_keys'));
        self::assertSame(
            ['artifact_references', 'artifacts', 'commits', 'digs', 'files', 'line_ages'],
            $this->query($db, "SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name")->fetchAll(\PDO::FETCH_COLUMN),
        );
    }

    public function testReopeningDoesNotMigrateAgain(): void
    {
        Database::open($this->path)->pdo->exec("INSERT INTO digs (head_commit, status, started_at) VALUES ('abc', 'finished', '2024-01-01T00:00:00Z')");

        $db = Database::open($this->path);

        self::assertSame(2, $this->scalar($db, 'PRAGMA user_version'));
        self::assertSame(1, $this->scalar($db, 'SELECT COUNT(*) FROM digs'));
    }

    public function testReadOnlyCanReadButNeverWrite(): void
    {
        Database::open($this->path)->pdo->exec("INSERT INTO digs (head_commit, status, started_at) VALUES ('abc', 'finished', '2024-01-01T00:00:00Z')");
        $db = Database::openReadOnly($this->path);

        self::assertSame(1, $this->scalar($db, 'SELECT COUNT(*) FROM digs'));
        $this->expectExceptionMessage('readonly');
        $db->pdo->exec('DELETE FROM digs');
    }

    public function testResetKeepsDigsAndDeletesEverythingElse(): void
    {
        $db = Database::open($this->path);
        $this->seed($db);

        $db->reset();

        self::assertSame(1, $this->scalar($db, 'SELECT COUNT(*) FROM digs'));
        foreach (['commits', 'files', 'line_ages', 'artifacts', 'artifact_references'] as $table) {
            self::assertSame(0, $this->scalar($db, "SELECT COUNT(*) FROM {$table}"), $table);
        }
    }

    public function testFqnLookupsIgnoreCase(): void
    {
        $db = Database::open($this->path);
        $this->seed($db);

        self::assertSame(1, $this->scalar($db, "SELECT COUNT(*) FROM artifacts WHERE fqn = 'acme\\money'"));
        self::assertSame(1, $this->scalar($db, "SELECT COUNT(*) FROM artifact_references WHERE to_fqn = 'ACME\\MONEY'"));
    }

    public function testTransactionRollsBackOnException(): void
    {
        $db = Database::open($this->path);

        $caught = null;
        try {
            $db->transaction(static function (Database $db): void {
                $db->pdo->exec("INSERT INTO digs (head_commit, status, started_at) VALUES ('abc', 'running', '2024-01-01T00:00:00Z')");
                throw new \RuntimeException('boom');
            });
        } catch (\RuntimeException $e) {
            $caught = $e->getMessage();
        }

        self::assertSame('boom', $caught);

        self::assertSame(0, $this->scalar($db, 'SELECT COUNT(*) FROM digs'));
        self::assertSame('done', $db->transaction(static fn (): string => 'done'));
    }

    private function scalar(Database $db, string $sql): mixed
    {
        return $this->query($db, $sql)->fetchColumn();
    }

    private function query(Database $db, string $sql): \PDOStatement
    {
        $statement = $db->pdo->query($sql);
        self::assertNotFalse($statement);

        return $statement;
    }

    private function seed(Database $db): void
    {
        $db->pdo->exec(<<<'SQL'
            INSERT INTO digs (head_commit, status, started_at) VALUES ('abc', 'finished', '2024-01-01T00:00:00Z');
            INSERT INTO commits (id, hash, author_name, author_email, committed_at) VALUES (1, 'abc', 'Alice', 'a@x', '2024-01-01T00:00:00Z');
            INSERT INTO files (id, path, line_count) VALUES (1, 'src/Money.php', 3);
            INSERT INTO line_ages (file_id, line_number, commit_id) VALUES (1, 1, 1);
            INSERT INTO artifacts (id, file_id, kind, fqn, start_line, end_line) VALUES (1, 1, 'class', 'Acme\Money', 1, 3);
            INSERT INTO artifact_references (from_artifact_id, to_fqn, kind) VALUES (1, 'Acme\Money', 'new');
            SQL);
    }
}
