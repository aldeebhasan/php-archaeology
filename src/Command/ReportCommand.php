<?php

declare(strict_types=1);

namespace CodeArchaeology\Command;

use CodeArchaeology\Analyzer\ErosionDetector;
use CodeArchaeology\Analyzer\FossilDetector;
use CodeArchaeology\Analyzer\LivingFossilDetector;
use CodeArchaeology\Model\Confidence;
use CodeArchaeology\Model\Fossil;
use CodeArchaeology\Project\Config;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'report', description: 'Print the expedition report of the last dig')]
final class ReportCommand extends BaseCommand
{
    private const TOP = 10;

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        [$db, $dugAt] = $this->lastDig();
        $config = Config::load($this->project);

        $statement = $db->pdo->query('SELECT a.fqn, a.kind, a.born_at, f.path, a.start_line FROM artifacts a JOIN files f ON f.id = a.file_id
            WHERE a.born_at IS NOT NULL ORDER BY a.born_at, a.fqn LIMIT ' . self::TOP);
        $count = $db->pdo->query('SELECT COUNT(*) FROM artifacts');
        assert($statement !== false && $count !== false); // ERRMODE_EXCEPTION throws instead of returning false
        /** @var list<array{string, string, string, string, int}> $oldest */
        $oldest = $statement->fetchAll(\PDO::FETCH_NUM);
        $fossils = array_count_values(array_map(
            static fn (Fossil $f): string => $f->confidence->value,
            (new FossilDetector($db, $config, $this->now))->detect(),
        ));
        $erosion = array_slice((new ErosionDetector($db, $config))->detect(), 0, self::TOP, true);

        $io->title('Expedition report: ' . $this->projectName());
        $io->writeln(['<fg=gray>A summary of the last dig: how old the code is, what looks dead, and where it keeps changing.</>', '']);
        $line = static fn (string $label, string $value) => $io->writeln(sprintf('%-22s %s', $label . ':', $value));
        $line('Dug on', substr($dugAt, 0, 10));
        $line('Artifacts found', number_format((int) $count->fetchColumn()));
        $line('Oldest artifact', $oldest === [] ? '-' : "{$oldest[0][0]}  (born " . substr($oldest[0][2], 0, 10) . ')');
        $line('Fossils', sprintf(
            '%d (%s)',
            array_sum($fossils),
            implode(', ', array_map(static fn (Confidence $c): string => ($fossils[$c->value] ?? 0) . " {$c->value}", Confidence::cases())),
        ));
        $line('Living fossils', (string) count((new LivingFossilDetector($db, $config, $this->now))->detect()));
        $line('Top erosion zone', $erosion === [] ? '-' : array_key_first($erosion) . '  (' . reset($erosion) . ' changes)');

        $io->section('Oldest artifacts');
        $io->writeln(['<fg=gray>The ' . self::TOP . ' classes, methods and functions born first, dated by their oldest line still in HEAD.</>', '']);
        $io->table(['Artifact', 'Kind', 'Born', 'Location'], array_map(
            static fn (array $a): array => [$a[0], $a[1], substr($a[2], 0, 10), "{$a[3]}:{$a[4]}"],
            $oldest,
        ));

        $io->section('Erosion zones');
        $io->writeln(["<fg=gray>The files changed most often (top {$config->erosionTopPercent}% by commits). Code that keeps changing is often fragile or does too much.</>", '']);
        $io->table(['File', 'Changes'], array_map(null, array_keys($erosion), array_values($erosion)));

        return Command::SUCCESS;
    }

    /** The host's composer.json name, else its folder name. composer.json is untrusted, so anything odd falls back. */
    private function projectName(): string
    {
        $composer = json_decode((string) @file_get_contents($this->project->root . '/composer.json'), true);
        $name = is_array($composer) ? ($composer['name'] ?? null) : null;

        return is_string($name) && $name !== '' ? $name : basename($this->project->root);
    }
}
