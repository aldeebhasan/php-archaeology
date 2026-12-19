<?php

declare(strict_types=1);

namespace CodeArchaeology\Web;

use CodeArchaeology\Analyzer\FossilDetector;
use CodeArchaeology\Analyzer\LivingFossilDetector;
use CodeArchaeology\Model\Artifact;
use CodeArchaeology\Model\Fossil;
use CodeArchaeology\Project\Config;
use CodeArchaeology\Storage\Database;

/** The fossils screen's data, and the row shapes `--format=json` shares with it. */
final class FossilsData
{
    /**
     * @return array{
     *     fossils: list<array{fqn: string, kind: string, last_changed: string, confidence: string, path: string, line: int, end_line: int}>,
     *     living: list<array{fqn: string, kind: string, path: string, line: int}>
     * }
     */
    public static function build(Database $db, Config $config, \DateTimeImmutable $now): array
    {
        return [
            'fossils' => array_map(self::fossil(...), (new FossilDetector($db, $config, $now))->detect()),
            'living' => array_map(self::artifact(...), (new LivingFossilDetector($db, $config, $now))->detect()),
        ];
    }

    /** @return array{fqn: string, kind: string, last_changed: string, confidence: string, path: string, line: int, end_line: int} */
    public static function fossil(Fossil $f): array
    {
        return [
            'fqn' => $f->artifact->fqn,
            'kind' => $f->artifact->kind->value,
            'last_changed' => substr($f->lastChangedAt, 0, 10),
            'confidence' => $f->confidence->value,
            'path' => $f->artifact->path,
            'line' => $f->artifact->startLine,
            'end_line' => $f->artifact->endLine, // the fossil map shades these lines
        ];
    }

    /** @return array{fqn: string, kind: string, path: string, line: int} */
    public static function artifact(Artifact $a): array
    {
        return ['fqn' => $a->fqn, 'kind' => $a->kind->value, 'path' => $a->path, 'line' => $a->startLine];
    }
}
