<?php

declare(strict_types=1);

namespace CodeArchaeology\Excavator;

use CodeArchaeology\Model\Commit;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

/** Which commit last touched each line of a file at HEAD (D5). Paths are relative to the project root. */
final readonly class GitBlameReader
{
    private const IGNORE_REVS = '.git-blame-ignore-revs';

    public function __construct(private string $repoPath)
    {
    }

    /**
     * D31: blames up to $workers files at once, yielding in the given order.
     *
     * @param list<string> $paths
     * @return \Generator<string, Blame|ProcessFailedException> path => its blame, or why git failed
     */
    public function blameAll(array $paths, int $workers): \Generator
    {
        /** @var list<array{string, Process}> $running */
        $running = [];
        foreach ($paths as $i => $path) {
            $process = new Process(['git', ...$this->blameArgs($path)], $this->repoPath, timeout: null);
            $process->start();
            $running[] = [$path, $process];

            while ($running !== [] && (count($running) >= $workers || $i === array_key_last($paths))) {
                [$done, $process] = array_shift($running);
                $process->wait();
                yield $done => $process->isSuccessful() ? self::parse($process->getOutput()) : new ProcessFailedException($process);
            }
        }
    }

    /**
     * D31: the files' content at HEAD from one `git cat-file --batch`. A path git cannot read as a file is left out.
     *
     * @param list<string> $paths
     * @return array<string, string>
     */
    public function sources(array $paths): array
    {
        // shortcut: the batch protocol is line-based, so a path with a newline is left out; use `-Z` once git 2.38 is the minimum.
        $paths = array_values(array_filter($paths, static fn (string $path): bool => !str_contains($path, "\n")));
        // `./` makes the path relative to the cwd, like ls-tree and blame; a bare `HEAD:path` is relative to the repo root.
        $input = implode('', array_map(static fn (string $path): string => "HEAD:./{$path}\n", $paths));
        $output = (new Process(['git', 'cat-file', '--batch'], $this->repoPath, null, $input, null))->mustRun()->getOutput();

        $sources = [];
        $offset = 0;
        foreach ($paths as $path) {
            $eol = (int) strpos($output, "\n", $offset);
            // `<oid> <type> <size>`, then the content and a newline; `<object> missing` has no content
            if (preg_match('/^[0-9a-f]+ (\w+) (\d+)$/', substr($output, $offset, $eol - $offset), $m) === 1) {
                if ($m[1] === 'blob') {
                    $sources[$path] = substr($output, $eol + 1, (int) $m[2]);
                }
                $eol += (int) $m[2] + 1;
            }
            $offset = $eol + 1;
        }

        return $sources;
    }

    public static function parse(string $porcelain): Blame
    {
        $lines = [];
        $commits = [];
        $fields = [];
        $hash = null;

        foreach (explode("\n", $porcelain) as $row) {
            if (preg_match('/^([0-9a-f]{40,64}) \d+ (\d+)/', $row, $m) === 1) {
                [$hash, $lines[(int) $m[2]], $fields] = [$m[1], $m[1], []];
            } elseif (str_starts_with($row, "\t")) {
                // the content line closes each line's header block
                if ($hash !== null && !isset($commits[$hash])) {
                    $commits[$hash] = new Commit(
                        $hash,
                        $fields['author'] ?? '',
                        trim($fields['author-mail'] ?? '', '<>'),
                        gmdate('Y-m-d\TH:i:s\Z', (int) ($fields['author-time'] ?? 0)),
                        $fields['summary'] ?? '',
                    );
                }
            } elseif ($hash !== null && $row !== '') {
                [$key, $value] = explode(' ', $row, 2) + [1 => ''];
                $fields[$key] = $value;
            }
        }

        return new Blame($lines, $commits);
    }

    /** @return list<string> */
    private function blameArgs(string $path): array
    {
        // D26: -w skips whitespace-only changes, -M/-C follow lines moved within and between files,
        // and the ignore-revs file (git's convention) lists mass-edit commits such as code style runs.
        $ignore = is_file($this->repoPath . '/' . self::IGNORE_REVS) ? ['--ignore-revs-file', self::IGNORE_REVS] : [];

        return ['blame', '--line-porcelain', '-w', '-M', '-C', ...$ignore, 'HEAD', '--', $path];
    }
}
