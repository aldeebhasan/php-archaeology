<?php

declare(strict_types=1);

namespace CodeArchaeology\Project;

use Symfony\Component\Process\Process;

/** Checks the machine can dig at all, before any command touches the project. */
final readonly class Preflight
{
    /** @param array<string, \Closure(): bool> $checks failure message => check that returns true when OK */
    public function __construct(private array $checks)
    {
    }

    public static function standard(): self
    {
        return new self([
            'git is not installed or not on your PATH. Code Archaeology runs git to read the project history.' => static function (): bool {
                try {
                    return (new Process(['git', '--version']))->run() === 0;
                } catch (\Throwable) {
                    return false;
                }
            },
            'The pdo_sqlite PHP extension is not loaded. Enable it in php.ini (extension=pdo_sqlite); dig results are stored in SQLite.' => static fn (): bool => extension_loaded('pdo_sqlite'),
        ]);
    }

    /** @throws PreflightFailed with every failed check, so the user fixes them in one go */
    public function run(): void
    {
        $failed = array_keys(array_filter($this->checks, static fn (\Closure $check): bool => !$check()));

        if ($failed !== []) {
            throw new PreflightFailed(implode("\n", $failed));
        }
    }
}
