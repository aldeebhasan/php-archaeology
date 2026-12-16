<?php

declare(strict_types=1);

namespace CodeArchaeology\Analyzer;

use CodeArchaeology\Storage\Database;

/** Dates every artifact from the blame of its lines: oldest line, newest line, distinct authors. */
final readonly class CarbonDater
{
    private const LINES = 'FROM line_ages l JOIN commits c ON c.id = l.commit_id
        WHERE l.file_id = artifacts.file_id AND l.line_number BETWEEN artifacts.start_line AND artifacts.end_line';

    public function __construct(private Database $db)
    {
    }

    public function date(): void
    {
        $this->db->pdo->exec('UPDATE artifacts SET
            born_at = (SELECT MIN(c.committed_at) ' . self::LINES . '),
            last_changed_at = (SELECT MAX(c.committed_at) ' . self::LINES . '),
            author_count = (SELECT COUNT(DISTINCT c.author_email) ' . self::LINES . ')');
    }
}
