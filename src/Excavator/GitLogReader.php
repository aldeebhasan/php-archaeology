<?php

declare(strict_types=1);

namespace CodeArchaeology\Excavator;

use CodeArchaeology\Model\Commit;
use Symfony\Component\Process\Process;

/** Reads every commit reachable from HEAD, plus how often each path changed (D6–D8). */
final readonly class GitLogReader
{
    private const RECORD = "\x1e";
    private const FIELD = "\x1f";

    public function __construct(private string $repoPath)
    {
    }

    public function read(): GitLog
    {
        // shortcut: buffers whole git log output, stream via Process iterator if memory hurts on huge repos.
        $process = new Process(
            ['git', '-c', 'core.quotePath=false', 'log', 'HEAD', '--format=%x1e%H%x1f%an%x1f%ae%x1f%aI%x1f%s', '--name-only'],
            $this->repoPath,
            timeout: null, // big histories take longer than Symfony's 60s default
        );

        return self::parse($process->mustRun()->getOutput());
    }

    public static function parse(string $output): GitLog
    {
        $commits = [];
        $churn = [];

        foreach (explode(self::RECORD, $output) as $record) {
            if ($record === '') {
                continue;
            }

            $lines = explode("\n", $record);
            $fields = explode(self::FIELD, array_shift($lines));
            if (count($fields) !== 5) {
                throw new \UnexpectedValueException('Unexpected git log record: ' . substr($record, 0, 200));
            }
            [$hash, $name, $email, $date, $subject] = $fields;

            $commits[] = new Commit($hash, $name, $email, self::utc($date), $subject);

            foreach ($lines as $path) {
                if ($path !== '') {
                    $churn[$path] = ($churn[$path] ?? 0) + 1;
                }
            }
        }

        return new GitLog($commits, $churn);
    }

    private static function utc(string $isoDate): string
    {
        return (new \DateTimeImmutable($isoDate))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }
}
