<?php

declare(strict_types=1);

namespace CodeArchaeology\Web;

/** The age map's data: the dug files as a folder tree, each file with its line-weighted age (D18). */
final class AgeMapData
{
    private const SQL = 'SELECT f.path, f.line_count, f.change_count,
            AVG(julianday(:now) - julianday(c.committed_at)) AS avg_age_days, MIN(c.committed_at) AS born_at
        FROM files f LEFT JOIN line_ages l ON l.file_id = f.id LEFT JOIN commits c ON c.id = l.commit_id
        GROUP BY f.id ORDER BY f.path';

    /**
     * A d3.hierarchy() input: folders are `{name, children}`, files are `{name, path, lines, change_count, avg_age_days, born_at}`.
     *
     * @return array{name: string, children: list<array<string, mixed>>}
     */
    public static function tree(\PDO $pdo, \DateTimeImmutable $now): array
    {
        $rows = $pdo->prepare(self::SQL);
        $rows->execute(['now' => $now->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z')]);

        $root = ['name' => '', 'children' => []];
        /** @var array{path: string, line_count: int, change_count: int, avg_age_days: ?float, born_at: ?string} $row */
        foreach ($rows->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $folders = explode('/', $row['path']);
            $file = array_pop($folders);
            $root = self::insert($root, $folders, [
                'name' => $file,
                'path' => $row['path'],
                'lines' => (int) $row['line_count'],
                'change_count' => (int) $row['change_count'],
                'avg_age_days' => $row['avg_age_days'] === null ? null : round((float) $row['avg_age_days'], 1), // null: empty file
                'born_at' => $row['born_at'],
            ]);
        }

        return self::lists($root);
    }

    /**
     * Children are keyed by name while building; lists() turns them into lists at the end.
     *
     * @param array<string, mixed> $node
     * @param list<string> $folders
     * @param array<string, mixed> $file
     * @return array<string, mixed>
     */
    private static function insert(array $node, array $folders, array $file): array
    {
        $folder = array_shift($folders);
        if ($folder === null) {
            $node['children'][$file['name']] = $file;
        } else {
            $node['children'][$folder] = self::insert($node['children'][$folder] ?? ['name' => $folder, 'children' => []], $folders, $file);
        }

        return $node;
    }

    /**
     * @param array<string, mixed> $node
     * @return array{name: string, children: list<array<string, mixed>>}
     */
    private static function lists(array $node): array
    {
        $node['children'] = array_map(
            static fn (array $child): array => isset($child['children']) ? self::lists($child) : $child,
            array_values($node['children']),
        );

        /** @var array{name: string, children: list<array<string, mixed>>} $node */
        return $node;
    }
}
