<?php

declare(strict_types=1);

namespace CodeArchaeology\Analyzer;

use CodeArchaeology\Model\Artifact;
use CodeArchaeology\Model\ArtifactKind;
use CodeArchaeology\Project\Config;
use CodeArchaeology\Storage\Database;

/** Old, rarely changed code that much of the project still leans on (roadmap §8, D14, D23). */
final readonly class LivingFossilDetector
{
    // Refs from outside the artifact, as in FossilDetector, but exact names only: a name-only `::m` would count every `get()`.
    private const SQL = <<<'SQL'
        SELECT a.kind, a.fqn, f.path, a.start_line, a.end_line
        FROM artifacts a JOIN files f ON f.id = a.file_id
        JOIN artifact_references r ON r.to_fqn = a.fqn AND r.kind NOT IN ('dynamic', 'string')
        LEFT JOIN artifacts src ON src.id = r.from_artifact_id
        WHERE a.born_at < :born AND a.last_changed_at < :changed
          AND (src.fqn IS NULL OR (src.fqn <> a.fqn AND substr(src.fqn, 1, length(a.fqn) + 2) <> (a.fqn || '::') COLLATE NOCASE))
        GROUP BY a.id
        HAVING COUNT(*) >= :refs
        ORDER BY COUNT(*) DESC, a.fqn
        SQL;

    public function __construct(
        private Database $db,
        private Config $config,
        private \DateTimeImmutable $now,
    ) {
    }

    /** @return list<Artifact> most referenced first */
    public function detect(): array
    {
        $utc = $this->now->setTimezone(new \DateTimeZone('UTC'));
        $rows = $this->db->pdo->prepare(self::SQL);
        $rows->bindValue('born', $utc->modify("-{$this->config->livingFossilMinYears} years")->format('Y-m-d\TH:i:s\Z'));
        $rows->bindValue('changed', $utc->modify("-{$this->config->fossilMinAgeDays} days")->format('Y-m-d\TH:i:s\Z'));
        $rows->bindValue('refs', $this->config->livingFossilMinRefs, \PDO::PARAM_INT); // as text, SQLite sorts it above every count
        $rows->execute();

        /** @var list<array{kind: string, fqn: string, path: string, start_line: int, end_line: int}> $all */
        $all = $rows->fetchAll(\PDO::FETCH_ASSOC);

        return array_map(
            static fn (array $row): Artifact => new Artifact(ArtifactKind::from($row['kind']), $row['fqn'], $row['path'], (int) $row['start_line'], (int) $row['end_line']),
            $all,
        );
    }
}
