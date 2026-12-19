<?php

declare(strict_types=1);

namespace CodeArchaeology\Analyzer;

use CodeArchaeology\Project\Config;
use CodeArchaeology\Storage\Database;

/** The most changed files: where the code keeps wearing away (roadmap §8, D15). */
final readonly class ErosionDetector
{
    public function __construct(
        private Database $db,
        private Config $config,
    ) {
    }

    /** @return array<string, int> path => change count, most changed first */
    public function detect(): array
    {
        $pdo = $this->db->pdo;
        $changed = $pdo->query('SELECT COUNT(*) FROM files WHERE change_count > 0');
        assert($changed !== false); // ERRMODE_EXCEPTION throws instead of returning false
        $top = (int) ceil((int) $changed->fetchColumn() * $this->config->erosionTopPercent / 100);

        $rows = $pdo->prepare('SELECT path, change_count FROM files WHERE change_count > 0 ORDER BY change_count DESC, path LIMIT ?');
        $rows->execute([$top]);

        return array_map('intval', $rows->fetchAll(\PDO::FETCH_KEY_PAIR));
    }
}
