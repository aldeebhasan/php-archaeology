<?php

declare(strict_types=1);

namespace CodeArchaeology\Command;

use CodeArchaeology\Excavator\FileFinder;
use CodeArchaeology\Excavator\GitBlameReader;
use CodeArchaeology\Excavator\GitLogReader;
use CodeArchaeology\Model\Commit;
use CodeArchaeology\Project\Config;
use CodeArchaeology\Storage\Database;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

#[AsCommand(name: 'excavate', description: 'Dig the git history of this project into .archaeology/dig.sqlite')]
final class ExcavateCommand extends BaseCommand
{
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $project = $this->project;
        $config = Config::load($project);

        if ($project->isShallow()) {
            $io->warning('This is a shallow clone, so older history is missing and ages will look too young. Run `git fetch --unshallow` first.');
        }
        if ($project->isDirty()) {
            $io->note('You have uncommitted changes. The dig reads HEAD only, so they are not part of it.');
        }

        $db = Database::open($project->dbPath);
        $head = trim((new Process(['git', 'rev-parse', 'HEAD'], $project->root))->mustRun()->getOutput());
        $db->pdo->prepare("INSERT INTO digs (head_commit, status, started_at) VALUES (?, 'running', ?)")
            ->execute([$head, gmdate('Y-m-d\TH:i:s\Z')]);
        $digId = (int) $db->pdo->lastInsertId();

        try {
            $skipped = $db->transaction(fn (Database $db): array => $this->dig($db, $project->root, $config, $io));
        } catch (\Throwable $e) {
            $this->finish($db, $digId, 'failed');
            throw $e;
        }
        $this->finish($db, $digId, 'finished');

        foreach ($skipped as $path => $reason) {
            $io->warning("Skipped {$path}: {$reason}");
        }
        $statement = $db->pdo->query('SELECT COUNT(*) FROM files');
        assert($statement !== false); // ERRMODE_EXCEPTION throws instead of returning false
        $count = (int) $statement->fetchColumn();
        $io->success("Dug {$count} files" . ($skipped === [] ? '.' : ', skipped ' . count($skipped) . '.'));

        return Command::SUCCESS;
    }

    /** @return array<string, string> skipped path => reason (D17) */
    private function dig(Database $db, string $root, Config $config, SymfonyStyle $io): array
    {
        $db->reset();
        $pdo = $db->pdo;

        $log = (new GitLogReader($root))->read();
        $insertCommit = $pdo->prepare('INSERT INTO commits (hash, author_name, author_email, committed_at, message) VALUES (?, ?, ?, ?, ?)');
        /** @var array<string, int> $commitIds hash => id */
        $commitIds = [];
        $saveCommit = static function (Commit $c) use ($insertCommit, $pdo, &$commitIds): int {
            $insertCommit->execute([$c->hash, $c->authorName, $c->authorEmail, $c->committedAt, $c->message]);

            return $commitIds[$c->hash] = (int) $pdo->lastInsertId();
        };
        foreach ($log->commits as $commit) {
            $saveCommit($commit);
        }

        $insertFile = $pdo->prepare('INSERT INTO files (path, line_count, change_count) VALUES (?, ?, ?)');
        $insertLine = $pdo->prepare('INSERT INTO line_ages (file_id, line_number, commit_id) VALUES (?, ?, ?)');
        $blamer = new GitBlameReader($root);
        $skipped = [];

        foreach ($io->progressIterate((new FileFinder($root, $config->paths, $config->exclude))->find()) as $path) {
            try {
                $blame = $blamer->blame($path);
            } catch (ProcessFailedException $e) {
                $skipped[$path] = trim($e->getProcess()->getErrorOutput()) ?: 'git blame failed';
                continue;
            }

            $insertFile->execute([$path, count($blame->lines), $log->churn[$path] ?? 0]);
            $fileId = (int) $pdo->lastInsertId();

            foreach ($blame->lines as $number => $hash) {
                // every blamed commit is reachable from HEAD; the fallback covers a shallow clone's boundary
                $insertLine->execute([$fileId, $number, $commitIds[$hash] ?? $saveCommit($blame->commits[$hash])]);
            }
        }

        return $skipped;
    }

    private function finish(Database $db, int $digId, string $status): void
    {
        $db->pdo->prepare('UPDATE digs SET status = ?, finished_at = ? WHERE id = ?')
            ->execute([$status, gmdate('Y-m-d\TH:i:s\Z'), $digId]);
    }
}
