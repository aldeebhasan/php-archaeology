<?php

declare(strict_types=1);

namespace CodeArchaeology\Excavator;

use Symfony\Component\Process\Process;

/** The .php files at HEAD (D5) that the config says to dig (D9, D20). */
final readonly class FileFinder
{
    /**
     * @param list<string> $paths Config::$paths, relative to the project root
     * @param list<string> $exclude Config::$exclude
     */
    public function __construct(
        private string $repoPath,
        private array $paths,
        private array $exclude,
    ) {
    }

    /** @return list<string> */
    public function find(): array
    {
        $process = new Process(['git', 'ls-tree', '-r', '--name-only', '-z', 'HEAD'], $this->repoPath, timeout: null);

        return $this->filter(array_values(array_filter(explode("\0", $process->mustRun()->getOutput()))));
    }

    /**
     * @param list<string> $files
     * @return list<string>
     */
    public function filter(array $files): array
    {
        return array_values(array_filter(
            $files,
            fn (string $file): bool => str_ends_with(strtolower($file), '.php')
                && $this->matchesAny($file, $this->paths)
                && !$this->matchesAny($file, $this->exclude),
        ));
    }

    /** @param list<string> $entries */
    private function matchesAny(string $file, array $entries): bool
    {
        foreach ($entries as $entry) {
            $entry = trim(preg_replace('#^\./#', '', $entry) ?? $entry, '/');

            $matches = match (true) {
                $entry === '' || $entry === '.' => true,
                str_contains($entry, '*') => fnmatch($entry, $file, FNM_NOESCAPE) || fnmatch($entry . '/*', $file, FNM_NOESCAPE),
                default => $file === $entry || str_starts_with($file, $entry . '/'),
            };

            if ($matches) {
                return true;
            }
        }

        return false;
    }
}
