<?php

declare(strict_types=1);

namespace CodeArchaeology\Command;

use CodeArchaeology\Analyzer\CarbonDater;
use CodeArchaeology\Excavator\FileFinder;
use CodeArchaeology\Excavator\GitBlameReader;
use CodeArchaeology\Excavator\GitLogReader;
use CodeArchaeology\Model\Commit;
use CodeArchaeology\Parser\ArtifactExtractor;
use CodeArchaeology\Parser\ReferenceCollector;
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
    private const WORKERS = 8;
    private const CHUNK = 500;

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $started = microtime(true);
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
        $statement = $db->pdo->query('SELECT (SELECT COUNT(*) FROM files), (SELECT COUNT(*) FROM artifacts), (SELECT COUNT(*) FROM commits)');
        assert($statement !== false); // ERRMODE_EXCEPTION throws instead of returning false
        [$files, $artifacts, $commits] = $statement->fetch(\PDO::FETCH_NUM) ?: [0, 0, 0];
        $io->success(sprintf(
            'Dug %d files, %d artifacts, %d commits, %d skipped in %.1fs.',
            $files, $artifacts, $commits, count($skipped), microtime(true) - $started,
        ));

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
        $insertArtifact = $pdo->prepare('INSERT INTO artifacts (file_id, kind, fqn, start_line, end_line, private) VALUES (?, ?, ?, ?, ?, ?)');
        $insertReference = $pdo->prepare('INSERT INTO artifact_references (from_artifact_id, to_fqn, kind) VALUES (?, ?, ?)');
        $blamer = new GitBlameReader($root);
        $skipped = [];

        $paths = (new FileFinder($root, $config->paths, $config->exclude))->find();
        $io->progressStart(count($paths));

        // D31: chunks bound the memory the sources take
        foreach (array_chunk($paths, self::CHUNK) as $chunk) {
            $sources = $blamer->sources($chunk);
            foreach ($blamer->blameAll($chunk, self::WORKERS) as $path => $blame) {
                $io->progressAdvance();
                if ($blame instanceof ProcessFailedException) {
                    $skipped[$path] = trim($blame->getProcess()->getErrorOutput()) ?: 'git failed';
                    continue;
                }
                if (!isset($sources[$path])) {
                    $skipped[$path] = 'git could not read it at HEAD';
                    continue;
                }
                try {
                    $references = new ReferenceCollector();
                    $artifacts = ArtifactExtractor::extract($path, $sources[$path], $references);
                } catch (\PhpParser\Error $e) {
                    $skipped[$path] = $e->getMessage();
                    continue;
                }

                $insertFile->execute([$path, count($blame->lines), $log->churn[$path] ?? 0]);
                $fileId = (int) $pdo->lastInsertId();

                foreach ($blame->lines as $number => $hash) {
                    // every blamed commit is reachable from HEAD; the fallback covers a shallow clone's boundary
                    $insertLine->execute([$fileId, $number, $commitIds[$hash] ?? $saveCommit($blame->commits[$hash])]);
                }
                /** @var array<string, int> $artifactIds fqn => id, within this file */
                $artifactIds = [];
                foreach ($artifacts as $a) {
                    $insertArtifact->execute([$fileId, $a->kind->value, $a->fqn, $a->startLine, $a->endLine, (int) $a->private]);
                    $artifactIds[$a->fqn] = (int) $pdo->lastInsertId();
                }
                foreach ($references->references as $r) {
                    $insertReference->execute([$r->fromFqn === null ? null : $artifactIds[$r->fromFqn] ?? null, $r->toFqn, $r->kind]);
                }
            }
        }
        $io->progressFinish();

        (new CarbonDater($db))->date();

        return $skipped;
    }

    private function finish(Database $db, int $digId, string $status): void
    {
        $db->pdo->prepare('UPDATE digs SET status = ?, finished_at = ? WHERE id = ?')
            ->execute([$status, gmdate('Y-m-d\TH:i:s\Z'), $digId]);
    }
}
