<?php

declare(strict_types=1);

namespace CodeArchaeology\Excavator;

use CodeArchaeology\Model\Commit;
use Symfony\Component\Process\Process;

/** Which commit last touched each line of a file at HEAD (D5). Paths are relative to the project root. */
final readonly class GitBlameReader
{
    private const IGNORE_REVS = '.git-blame-ignore-revs';

    public function __construct(private string $repoPath)
    {
    }

    public function blame(string $path): Blame
    {
        // D26: -w skips whitespace-only changes, -M/-C follow lines moved within and between files,
        // and the ignore-revs file (git's convention) lists mass-edit commits such as code style runs.
        $ignore = is_file($this->repoPath . '/' . self::IGNORE_REVS) ? ['--ignore-revs-file', self::IGNORE_REVS] : [];

        return self::parse($this->git(...['blame', '--line-porcelain', '-w', '-M', '-C', ...$ignore, 'HEAD', '--', $path]));
    }

    public function source(string $path): string
    {
        // `./` makes the path relative to the cwd, like ls-tree and blame; a bare `HEAD:path` is relative to the repo root.
        return $this->git('show', 'HEAD:./' . $path);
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

    private function git(string ...$args): string
    {
        return (new Process(['git', ...$args], $this->repoPath, timeout: null))->mustRun()->getOutput();
    }
}
