<?php

declare(strict_types=1);

namespace CodeArchaeology\Command;

use CodeArchaeology\Analyzer\ErosionDetector;
use CodeArchaeology\Analyzer\FossilDetector;
use CodeArchaeology\Analyzer\LivingFossilDetector;
use CodeArchaeology\Model\Confidence;
use CodeArchaeology\Model\Fossil;
use CodeArchaeology\Project\Config;
use CodeArchaeology\Web\FossilsData;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'report', description: 'Print the expedition report of the last dig')]
final class ReportCommand extends BaseCommand
{
    private const TOP = 10;

    protected function configure(): void
    {
        $this->addFormatOption();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $json = $this->wantsJson($input);
        [$db, $dugAt] = $this->lastDig();
        $config = Config::load($this->project);

        $oldest = $db->pdo->query('SELECT a.fqn, a.kind, substr(a.born_at, 1, 10) AS born, f.path, a.start_line AS line
            FROM artifacts a JOIN files f ON f.id = a.file_id
            WHERE a.born_at IS NOT NULL ORDER BY a.born_at, a.fqn LIMIT ' . self::TOP);
        $count = $db->pdo->query('SELECT COUNT(*) FROM artifacts');
        assert($oldest !== false && $count !== false); // ERRMODE_EXCEPTION throws instead of returning false
        $confidence = array_count_values(array_map(
            static fn (Fossil $f): string => $f->confidence->value,
            (new FossilDetector($db, $config, $this->now))->detect(),
        ));
        $fossils = ['total' => array_sum($confidence)];
        foreach (Confidence::cases() as $c) {
            $fossils[$c->value] = $confidence[$c->value] ?? 0;
        }
        $oldestRows = [];
        /** @var array{fqn: string, kind: string, born: string, path: string, line: int|string} $row */
        foreach ($oldest->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $oldestRows[] = array_merge($row, ['line' => (int) $row['line']]);
        }
        $erosion = [];
        foreach (array_slice((new ErosionDetector($db, $config))->detect(), 0, self::TOP, true) as $path => $changes) {
            $erosion[] = ['path' => (string) $path, 'changes' => $changes];
        }

        $report = [
            'project' => $this->projectName(),
            'dug_at' => $dugAt,
            'artifacts' => (int) $count->fetchColumn(),
            'oldest' => $oldestRows,
            'fossils' => $fossils,
            'living_fossils' => array_map(FossilsData::artifact(...), (new LivingFossilDetector($db, $config, $this->now))->detect()),
            'erosion_zones' => $erosion,
        ];

        if ($json) {
            $this->writeJson($output, $report);
        } else {
            $this->text(new SymfonyStyle($input, $output), $report, $config->erosionTopPercent);
        }

        return Command::SUCCESS;
    }

    /**
     * @param array{project: string, dug_at: string, artifacts: int, oldest: list<array{fqn: string, kind: string, born: string, path: string, line: int}>,
     *     fossils: array<string, int>, living_fossils: list<array<string, mixed>>, erosion_zones: list<array{path: string, changes: int}>} $report
     */
    private function text(SymfonyStyle $io, array $report, int $erosionTopPercent): void
    {
        $oldest = $report['oldest'];
        $erosion = $report['erosion_zones'];

        $io->title('Expedition report: ' . $report['project']);
        $io->writeln(['<fg=gray>A summary of the last dig: how old the code is, what looks dead, and where it keeps changing.</>', '']);
        $line = static fn (string $label, string $value) => $io->writeln(sprintf('%-22s %s', $label . ':', $value));
        $line('Dug on', substr($report['dug_at'], 0, 10));
        $line('Artifacts found', number_format($report['artifacts']));
        $line('Oldest artifact', $oldest === [] ? '-' : "{$oldest[0]['fqn']}  (born {$oldest[0]['born']})");
        $line('Fossils', sprintf(
            '%d (%s)',
            $report['fossils']['total'],
            implode(', ', array_map(static fn (Confidence $c): string => $report['fossils'][$c->value] . " {$c->value}", Confidence::cases())),
        ));
        $line('Living fossils', (string) count($report['living_fossils']));
        $line('Top erosion zone', $erosion === [] ? '-' : "{$erosion[0]['path']}  ({$erosion[0]['changes']} changes)");

        $io->section('Oldest artifacts');
        $io->writeln(['<fg=gray>The ' . self::TOP . ' classes, methods and functions born first, dated by their oldest line still in HEAD.</>', '']);
        $io->table(['Artifact', 'Kind', 'Born', 'Location'], array_map(
            static fn (array $a): array => [$a['fqn'], $a['kind'], $a['born'], "{$a['path']}:{$a['line']}"],
            $oldest,
        ));

        $io->section('Erosion zones');
        $io->writeln(["<fg=gray>The files changed most often (top {$erosionTopPercent}% by commits). Code that keeps changing is often fragile or does too much.</>", '']);
        $io->table(['File', 'Changes'], array_map(static fn (array $e): array => [$e['path'], $e['changes']], $erosion));
    }

    /** The host's composer.json name, else its folder name. composer.json is untrusted, so anything odd falls back. */
    private function projectName(): string
    {
        $composer = json_decode((string) @file_get_contents($this->project->root . '/composer.json'), true);
        $name = is_array($composer) ? ($composer['name'] ?? null) : null;

        return is_string($name) && $name !== '' ? $name : basename($this->project->root);
    }
}
