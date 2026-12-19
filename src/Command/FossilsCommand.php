<?php

declare(strict_types=1);

namespace CodeArchaeology\Command;

use CodeArchaeology\Analyzer\FossilDetector;
use CodeArchaeology\Model\Confidence;
use CodeArchaeology\Model\Fossil;
use CodeArchaeology\Project\Baseline;
use CodeArchaeology\Project\Config;
use CodeArchaeology\Web\FossilsData;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'fossils', description: 'List probably dead code: old artifacts nothing references')]
final class FossilsCommand extends BaseCommand
{
    protected function configure(): void
    {
        $this
            ->addOption('confidence', null, InputOption::VALUE_REQUIRED, 'Minimum confidence: high, medium or low', 'low')
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Show at most this many fossils in the table (JSON lists all)', '50')
            ->addOption('fail-above', null, InputOption::VALUE_REQUIRED, 'Exit with code 1 when there are more fossils than this (for CI)')
            ->addOption('baseline', null, InputOption::VALUE_OPTIONAL, 'Hide the fossils listed in this baseline file', false)
            ->addOption('generate-baseline', null, InputOption::VALUE_OPTIONAL, 'Write every current fossil to this baseline file and stop', false);
        $this->addFormatOption();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $levels = Confidence::cases(); // high to low
        $min = Confidence::tryFrom((string) $input->getOption('confidence'))
            ?? throw new InvalidOptionException('--confidence must be high, medium or low.');
        $limit = filter_var($input->getOption('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            ?: throw new InvalidOptionException('--limit must be a whole number of at least 1.');
        $allowed = array_slice($levels, 0, (int) array_search($min, $levels, true) + 1);
        $failAbove = $input->getOption('fail-above');
        if ($failAbove !== null) {
            $failAbove = filter_var($failAbove, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ($failAbove === false) {
                throw new InvalidOptionException('--fail-above must be a whole number of at least 0.');
            }
        }
        $json = $this->wantsJson($input);

        $io = new SymfonyStyle($input, $output);
        [$db] = $this->lastDig();
        $fossils = (new FossilDetector($db, Config::load($this->project), $this->now))->detect();

        $generate = $this->baselinePath($input->getOption('generate-baseline'));
        if ($generate !== null) {
            Baseline::of($fossils)->save($generate);
            $io->success(sprintf('Wrote %d fossils to %s. Commit it, then `archaeo fossils --baseline` shows only new ones.', count($fossils), $generate));

            return Command::SUCCESS;
        }
        $baseline = $this->baselinePath($input->getOption('baseline'));
        if ($baseline !== null) {
            $known = count($fossils);
            [$fossils, $stale] = Baseline::load($baseline)->filter($fossils);
            $notes = [sprintf('Hiding %d known fossils listed in %s.', $known - count($fossils), basename($baseline))];
            if ($stale > 0) {
                $notes[] = "{$stale} baseline entries are no longer fossils (removed or used again). Run --generate-baseline to drop them.";
            }
            $io->getErrorStyle()->note($notes); // stderr, so --format=json stays clean
        }
        $fossils = array_values(array_filter($fossils, static fn (Fossil $f): bool => in_array($f->confidence, $allowed, true)));

        if ($json) {
            $this->writeJson($output, array_map(FossilsData::fossil(...), $fossils));
        } elseif ($fossils === []) {
            $io->success("No fossils with {$min->value} confidence or better.");
        } else {
            $this->table($io, $fossils, $limit);
        }

        if ($failAbove !== null && count($fossils) > $failAbove) {
            $io->getErrorStyle()->error(sprintf(
                '%d fossils with %s confidence or better, more than the allowed %d.',
                count($fossils),
                $min->value,
                $failAbove,
            ));

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    /** `false`: option not given; `null`: given without a value, so the default file; else a path from the project root. */
    private function baselinePath(mixed $option): ?string
    {
        if ($option === false) {
            return null;
        }
        $path = is_string($option) && $option !== '' ? $option : Baseline::FILE;

        return str_starts_with($path, '/') ? $path : $this->project->root . '/' . $path;
    }

    /** @param list<Fossil> $fossils */
    private function table(SymfonyStyle $io, array $fossils, int $limit): void
    {
        $io->table(
            ['Artifact', 'Kind', 'Last changed', 'Confidence', 'Location'],
            array_map(static fn (Fossil $f): array => [
                $f->artifact->fqn,
                $f->artifact->kind->value,
                substr($f->lastChangedAt, 0, 10),
                $f->confidence->value,
                "{$f->artifact->path}:{$f->artifact->startLine}",
            ], array_slice($fossils, 0, $limit)),
        );
        $io->writeln(count($fossils) > $limit
            ? sprintf('Showing the %d oldest of %d fossils. Use --limit to see more.', $limit, count($fossils))
            : sprintf('%d fossils.', count($fossils)));
    }
}
