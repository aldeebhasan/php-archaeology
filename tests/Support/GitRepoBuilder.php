<?php

declare(strict_types=1);

namespace CodeArchaeology\Tests\Support;

use Symfony\Component\Process\Process;

/**
 * Builds a throwaway git repo with scripted commits, so tests never depend on this repo's own history.
 *
 *     $path = GitRepoBuilder::create()
 *         ->commit('2019-03-01', 'Alice <alice@acme.test>', ['src/A.php' => '<?php …'], 'Add A')
 *         ->build();
 *
 * The caller removes the repo in tearDown with GitRepoBuilder::remove($path).
 */
final class GitRepoBuilder
{
    /** @var list<array{date: string, name: string, email: string, files: array<string, string>, message: string}> */
    private array $commits = [];

    public static function create(): self
    {
        return new self();
    }

    /**
     * @param string $date `Y-m-d` (stored as 12:00 UTC) or anything git accepts as a date
     * @param string $author `Name <email>`
     * @param array<string, string> $files path => full new content
     */
    public function commit(string $date, string $author, array $files, string $message): self
    {
        if (preg_match('/^(.+?) <(.+)>$/', $author, $m) !== 1) {
            throw new \InvalidArgumentException("Author must be 'Name <email>', got '{$author}'.");
        }
        $this->commits[] = ['date' => $date, 'name' => $m[1], 'email' => $m[2], 'files' => $files, 'message' => $message];

        return $this;
    }

    public function build(): string
    {
        $path = (string) realpath(sys_get_temp_dir()) . '/archaeo-repo-' . bin2hex(random_bytes(4));
        mkdir($path);

        $this->git($path, [], 'init', '--quiet', '-b', 'main');
        $this->git($path, [], 'config', 'user.name', 'Builder');
        $this->git($path, [], 'config', 'user.email', 'builder@acme.test');
        $this->git($path, [], 'config', 'commit.gpgsign', 'false');

        foreach ($this->commits as $commit) {
            $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $commit['date']) === 1 ? $commit['date'] . 'T12:00:00+00:00' : $commit['date'];

            foreach ($commit['files'] as $file => $content) {
                @mkdir(dirname($path . '/' . $file), 0777, true);
                file_put_contents($path . '/' . $file, $content);
            }

            $this->git($path, [], 'add', '--all');
            $this->git($path, [
                'GIT_AUTHOR_NAME' => $commit['name'],
                'GIT_AUTHOR_EMAIL' => $commit['email'],
                'GIT_AUTHOR_DATE' => $date,
                'GIT_COMMITTER_NAME' => $commit['name'],
                'GIT_COMMITTER_EMAIL' => $commit['email'],
                'GIT_COMMITTER_DATE' => $date,
            ], 'commit', '--quiet', '--allow-empty', '--no-verify', '-m', $commit['message']);
        }

        return $path;
    }

    public static function remove(string $path): void
    {
        (new Process(['rm', '-rf', $path]))->run();
    }

    /** @param array<string, string> $env */
    private function git(string $cwd, array $env, string ...$args): void
    {
        (new Process(['git', ...$args], $cwd, $env))->mustRun();
    }
}
