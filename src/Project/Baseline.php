<?php

declare(strict_types=1);

namespace CodeArchaeology\Project;

use CodeArchaeology\Model\Fossil;

/**
 * Fossils accepted as known (D30), so `fossils --baseline` shows only new ones. Committed next to archaeology.php.
 * Entries are FQNs, not lines, so moving code around keeps them valid.
 */
final readonly class Baseline
{
    public const FILE = 'archaeology-baseline.json';

    /** @param list<string> $fqns */
    private function __construct(public array $fqns)
    {
    }

    /** @param list<Fossil> $fossils */
    public static function of(array $fossils): self
    {
        $fqns = array_values(array_unique(array_map(static fn (Fossil $f): string => $f->artifact->fqn, $fossils)));
        sort($fqns);

        return new self($fqns);
    }

    /** Untrusted input: says clearly what is wrong with the file. */
    public static function load(string $path): self
    {
        if (!is_file($path)) {
            throw new \RuntimeException("No baseline at {$path}. Create it with `vendor/bin/archaeo fossils --generate-baseline`.");
        }
        $data = json_decode((string) file_get_contents($path), true);
        $fqns = is_array($data) ? ($data['fossils'] ?? null) : null;
        if (!is_array($fqns) || !array_is_list($fqns) || array_filter($fqns, 'is_string') !== $fqns) {
            throw new \RuntimeException("{$path} is not a baseline: expected {\"fossils\": [\"Fully\\\\Qualified\\\\Name\", ...]}.");
        }

        /** @var list<string> $fqns */
        return new self($fqns);
    }

    public function save(string $path): void
    {
        $json = json_encode(['fossils' => $this->fqns], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (file_put_contents($path, $json . "\n") === false) {
            throw new \RuntimeException("Could not write {$path}.");
        }
    }

    /**
     * @param list<Fossil> $fossils
     * @return array{list<Fossil>, int} the fossils not in the baseline, and how many entries no longer match a fossil
     */
    public function filter(array $fossils): array
    {
        $known = array_flip(array_map('strtolower', $this->fqns)); // PHP names are case-insensitive
        $new = array_values(array_filter($fossils, static fn (Fossil $f): bool => !isset($known[strtolower($f->artifact->fqn)])));
        $stale = count($known) - (count($fossils) - count($new));

        return [$new, max(0, $stale)];
    }
}
