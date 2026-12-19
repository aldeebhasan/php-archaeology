<?php

declare(strict_types=1);

namespace CodeArchaeology\Storage;

/** The dig database (.archaeology/dig.sqlite). One database = one project. */
final readonly class Database
{
    private const MIGRATIONS = __DIR__ . '/migrations';

    /** Children first, so foreign keys hold while deleting. */
    private const RESET_ORDER = ['artifact_references', 'artifacts', 'line_ages', 'files', 'commits'];

    private function __construct(public \PDO $pdo)
    {
    }

    public static function open(string $path): self
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
            throw new \RuntimeException("Could not create {$dir}.");
        }

        $pdo = new \PDO('sqlite:' . $path, null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('PRAGMA foreign_keys = ON');

        $db = new self($pdo);
        $db->migrate();

        return $db;
    }

    /** For the age map server (D24). Skips migrations: it cannot write, and the dig that made the file ran them. */
    public static function openReadOnly(string $path): self
    {
        $flags = class_exists(\Pdo\Sqlite::class) // PHP 8.4+; 8.5 deprecates the PDO::SQLITE_* constants
            ? [\Pdo\Sqlite::ATTR_OPEN_FLAGS => \Pdo\Sqlite::OPEN_READONLY]
            : [\PDO::SQLITE_ATTR_OPEN_FLAGS => \PDO::SQLITE_OPEN_READONLY];

        return new self(new \PDO('sqlite:' . $path, null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION] + $flags));
    }

    /** D16: every dig rebuilds from scratch; only the dig history survives. */
    public function reset(): void
    {
        foreach (self::RESET_ORDER as $table) {
            $this->pdo->exec("DELETE FROM {$table}");
        }
    }

    /**
     * @template T
     * @param callable(self): T $work
     * @return T
     */
    public function transaction(callable $work): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $result = $work($this);
            $this->pdo->commit();

            return $result;
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /** Runs each NNN_*.sql above PRAGMA user_version, each in its own transaction (D16). */
    private function migrate(): void
    {
        $statement = $this->pdo->query('PRAGMA user_version');
        assert($statement !== false); // ERRMODE_EXCEPTION throws instead of returning false
        $current = (int) $statement->fetchColumn();
        $files = glob(self::MIGRATIONS . '/[0-9][0-9][0-9]_*.sql') ?: [];
        sort($files);

        foreach ($files as $file) {
            $version = (int) basename($file);
            if ($version <= $current) {
                continue;
            }

            $this->transaction(function () use ($file, $version): void {
                $this->pdo->exec((string) file_get_contents($file));
                $this->pdo->exec("PRAGMA user_version = {$version}");
            });
        }
    }
}
