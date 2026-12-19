<?php

declare(strict_types=1);

namespace CodeArchaeology\Command;

use CodeArchaeology\Project\Preflight;
use CodeArchaeology\Project\Project;
use CodeArchaeology\Project\ProjectLocator;
use CodeArchaeology\Storage\Database;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** A command that works on the dig site. `list` and `help` don't extend this, so they run anywhere. */
abstract class BaseCommand extends Command
{
    protected Project $project;

    public function __construct(
        private readonly ?Preflight $preflight = null,
        private readonly ProjectLocator $locator = new ProjectLocator(),
        protected readonly \DateTimeImmutable $now = new \DateTimeImmutable(),
    ) {
        parent::__construct();
    }

    protected function initialize(InputInterface $input, OutputInterface $output): void
    {
        ($this->preflight ?? Preflight::standard())->run();
        $this->project = $this->locator->locate((string) getcwd());
    }

    /**
     * The dig database and when its last finished dig ended. A failed dig rolls back (D16), so the data is that dig's.
     *
     * @return array{Database, string}
     */
    protected function lastDig(): array
    {
        if (is_file($this->project->dbPath)) {
            $db = Database::open($this->project->dbPath);
            $statement = $db->pdo->query("SELECT finished_at FROM digs WHERE status = 'finished' ORDER BY id DESC LIMIT 1");
            assert($statement !== false); // ERRMODE_EXCEPTION throws instead of returning false
            $finishedAt = $statement->fetchColumn();
            if (is_string($finishedAt)) {
                return [$db, $finishedAt];
            }
        }

        throw new \RuntimeException('No finished dig yet. Run `vendor/bin/archaeo excavate` first.');
    }
}
