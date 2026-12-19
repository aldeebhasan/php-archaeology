<?php

declare(strict_types=1);

namespace CodeArchaeology\Analyzer;

use CodeArchaeology\Model\Artifact;
use CodeArchaeology\Model\ArtifactKind;
use CodeArchaeology\Model\Confidence;
use CodeArchaeology\Model\Fossil;
use CodeArchaeology\Project\Config;
use CodeArchaeology\Storage\Database;

/** Old artifacts with no inbound reference (roadmap §8, D11–D13). */
final readonly class FossilDetector
{
    // A ref counts unless it comes from the artifact itself or from inside it (a class's own methods).
    // A method also counts as referenced by any `::m` (D11).
    // shortcut: `Child::m()` does not match the inherited `Parent::m`, so such a static method shows up as a false fossil;
    // fix it when class hierarchies are stored.
    private const SQL = <<<'SQL'
        SELECT a.kind, a.fqn, f.path, a.start_line, a.end_line, a.last_changed_at
        FROM artifacts a JOIN files f ON f.id = a.file_id
        WHERE a.last_changed_at < :cutoff
          AND NOT EXISTS (
            SELECT 1 FROM artifact_references r LEFT JOIN artifacts src ON src.id = r.from_artifact_id
            WHERE r.kind NOT IN ('dynamic', 'string')
              AND (r.to_fqn = a.fqn OR (a.kind = 'method' AND r.to_fqn = substr(a.fqn, instr(a.fqn, '::'))))
              AND (src.fqn IS NULL OR (src.fqn <> a.fqn AND substr(src.fqn, 1, length(a.fqn) + 2) <> (a.fqn || '::') COLLATE NOCASE))
          )
        ORDER BY a.last_changed_at, a.fqn
        SQL;

    public function __construct(
        private Database $db,
        private Config $config,
        private \DateTimeImmutable $now,
    ) {
    }

    /** @return list<Fossil> oldest first */
    public function detect(): array
    {
        $pdo = $this->db->pdo;
        $cutoff = $this->now->setTimezone(new \DateTimeZone('UTC'))
            ->modify("-{$this->config->fossilMinAgeDays} days")->format('Y-m-d\TH:i:s\Z');
        $rows = $pdo->prepare(self::SQL);
        $rows->execute(['cutoff' => $cutoff]);

        $strings = $pdo->query("SELECT DISTINCT to_fqn FROM artifact_references WHERE kind = 'string'");
        $dynamic = $pdo->query("SELECT EXISTS (SELECT 1 FROM artifact_references WHERE kind = 'dynamic')");
        assert($strings !== false && $dynamic !== false); // ERRMODE_EXCEPTION throws instead of returning false
        $strings = array_flip(array_map('strtolower', $strings->fetchAll(\PDO::FETCH_COLUMN)));
        $fallback = $dynamic->fetchColumn() ? Confidence::Medium : Confidence::High;

        $fossils = [];
        /** @var array{kind: string, fqn: string, path: string, start_line: int, end_line: int, last_changed_at: string} $row */
        foreach ($rows->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            if ($this->isNeverFossil($row['fqn'])) {
                continue;
            }
            $named = array_intersect_key($strings, array_flip($this->names($row['fqn'])));
            $fossils[] = new Fossil(
                new Artifact(ArtifactKind::from($row['kind']), $row['fqn'], $row['path'], (int) $row['start_line'], (int) $row['end_line']),
                $row['last_changed_at'],
                $named === [] ? $fallback : Confidence::Low,
            );
        }

        return $fossils;
    }

    /** D12: magic methods, entry points and the methods of entry-point classes. */
    private function isNeverFossil(string $fqn): bool
    {
        $class = strstr($fqn, '::', true);
        if ($class !== false && str_starts_with(substr($fqn, strlen($class) + 2), '__')) {
            return true;
        }
        $class = $class ?: $fqn;
        foreach ($this->config->entryPoints as $pattern) {
            if (fnmatch($pattern, $fqn, FNM_NOESCAPE) || fnmatch($pattern, $class, FNM_NOESCAPE)) {
                return true;
            }
        }

        return false;
    }

    /**
     * D13: the names a string could use for the artifact, lowercased (PHP names are case-insensitive).
     *
     * @return list<string>
     */
    private function names(string $fqn): array
    {
        $fqn = strtolower($fqn);
        $slash = strrpos($fqn, '\\');
        $short = $slash === false ? $fqn : substr($fqn, $slash + 1);
        $colons = strpos($fqn, '::');
        $method = $colons === false ? [] : [substr($fqn, $colons + 2)];

        return [$fqn, $short, ...$method];
    }
}
