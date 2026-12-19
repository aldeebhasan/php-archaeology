<?php

declare(strict_types=1);

namespace CodeArchaeology\Analyzer;

use CodeArchaeology\Model\Artifact;
use CodeArchaeology\Model\ArtifactKind;
use CodeArchaeology\Model\Confidence;
use CodeArchaeology\Model\Fossil;
use CodeArchaeology\Project\Config;
use CodeArchaeology\Storage\Database;

/** Old artifacts with no inbound reference (roadmap §8, D11, D12, D27). */
final readonly class FossilDetector
{
    // A ref counts unless it comes from the artifact itself or from inside it (a class's own methods).
    // A method also counts as referenced by any `::m` (D11).
    // shortcut: `Child::m()` does not match the inherited `Parent::m`, so such a static method shows up as a false fossil;
    // fix it when class hierarchies are stored.
    private const SQL = <<<'SQL'
        SELECT a.kind, a.fqn, f.path, a.start_line, a.end_line, a.last_changed_at, a.private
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

    // D27: classes with an ancestor or trait that is not dug (a framework or vendor type), through any chain of dug ones.
    private const EXTENDS_OUTSIDE = <<<'SQL'
        WITH RECURSIVE parents(class, parent) AS (
            SELECT src.fqn, r.to_fqn FROM artifact_references r JOIN artifacts src ON src.id = r.from_artifact_id
            WHERE r.kind IN ('extends', 'implements', 'use_trait') AND src.kind <> 'method'
        ), ancestors(class, ancestor) AS (
            SELECT class, parent FROM parents
            UNION SELECT a.class, p.parent FROM ancestors a JOIN parents p ON p.class = a.ancestor
        )
        SELECT DISTINCT class FROM ancestors WHERE ancestor NOT IN (SELECT fqn FROM artifacts)
        SQL;

    // D27: the artifacts that make dynamic method calls; their classes' methods get medium confidence.
    private const DYNAMIC_FROM = <<<'SQL'
        SELECT DISTINCT src.fqn FROM artifact_references r JOIN artifacts src ON src.id = r.from_artifact_id
        WHERE r.kind = 'dynamic' AND r.to_fqn IN ('*::', '*()')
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

        $overridable = $this->lowercaseSet(self::EXTENDS_OUTSIDE);
        $dynamicClasses = $this->lowercaseSet(self::DYNAMIC_FROM);
        $strings = array_flip($this->column("SELECT DISTINCT to_fqn FROM artifact_references WHERE kind = 'string'"));
        $dynamic = array_flip($this->column("SELECT DISTINCT to_fqn FROM artifact_references WHERE kind = 'dynamic'"));

        $fossils = [];
        /** @var array{kind: string, fqn: string, path: string, start_line: int, end_line: int, last_changed_at: string, private: int} $row */
        foreach ($rows->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $kind = ArtifactKind::from($row['kind']);
            $class = strtolower(self::classOf($row['fqn']));
            if ($this->isNeverFossil($row['fqn'])
                || ($kind === ArtifactKind::Method && !$row['private'] && isset($overridable[$class]))) {
                continue; // D27: a non-private method of a class with an outside ancestor may be a hook the framework calls
            }
            $fossils[] = new Fossil(
                new Artifact($kind, $row['fqn'], $row['path'], (int) $row['start_line'], (int) $row['end_line'], (bool) $row['private']),
                $row['last_changed_at'],
                match (true) {
                    array_intersect_key($strings, array_flip(self::names($row['fqn']))) !== [] => Confidence::Low,
                    match ($kind) {
                        ArtifactKind::Method => isset($dynamicClasses[$class]), // `$this->$m()` / `$f()` inside its own class
                        ArtifactKind::Function_ => isset($dynamic['*()']),     // `$f()` / call_user_func anywhere
                        default => isset($dynamic['*']),                       // `new $c` / `$c::m()` anywhere
                    } => Confidence::Medium,
                    default => Confidence::High,
                },
            );
        }

        return $fossils;
    }

    /** @return array<int, mixed> */
    private function column(string $sql): array
    {
        $statement = $this->db->pdo->query($sql);
        assert($statement !== false); // ERRMODE_EXCEPTION throws instead of returning false

        return $statement->fetchAll(\PDO::FETCH_COLUMN);
    }

    /** @return array<string, int> lowercased class names (PHP names are case-insensitive) => index */
    private function lowercaseSet(string $sql): array
    {
        return array_flip(array_map(static fn (mixed $fqn): string => strtolower(self::classOf((string) $fqn)), $this->column($sql)));
    }

    /** `Ns\Class::method` → `Ns\Class`; anything else stays as it is. */
    private static function classOf(string $fqn): string
    {
        $colons = strpos($fqn, '::');

        return $colons === false ? $fqn : substr($fqn, 0, $colons);
    }

    /** D12: magic methods, entry points and the methods of entry-point classes. */
    private function isNeverFossil(string $fqn): bool
    {
        $class = self::classOf($fqn);
        if ($class !== $fqn && str_starts_with(substr($fqn, strlen($class) + 2), '__')) {
            return true;
        }
        foreach ($this->config->entryPoints as $pattern) {
            if (fnmatch($pattern, $fqn, FNM_NOESCAPE) || fnmatch($pattern, $class, FNM_NOESCAPE)) {
                return true;
            }
        }

        return false;
    }

    /**
     * D27: the names a string must spell out to point at the artifact, case-sensitively.
     * A method needs its class (`FaxGateway::send`), unless its own name is distinctive enough:
     * `'forceDeleteBills'` or `'send_fax'` point at one method, a plain word like `'send'` could mean anything.
     *
     * @return list<string>
     */
    private static function names(string $fqn): array
    {
        $class = self::classOf($fqn);
        $slash = strrpos($class, '\\');
        $names = [$fqn, $slash === false ? $fqn : substr($fqn, $slash + 1)];
        $method = substr($fqn, strlen($class) + 2);
        if ($method !== '' && preg_match('/^.+[A-Z_]/', $method) === 1) {
            $names[] = $method;
        }

        return $names;
    }
}
