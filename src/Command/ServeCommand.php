<?php

declare(strict_types=1);

namespace CodeArchaeology\Command;

use CodeArchaeology\Project\Preflight;
use CodeArchaeology\Project\ProjectLocator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Process\Process;

#[AsCommand(name: 'serve', description: 'Open the age map: a treemap of the files colored by age')]
final class ServeCommand extends BaseCommand
{
    private const ROUTER = __DIR__ . '/../../resources/web/index.php';

    /** @param ?\Closure(Process, OutputInterface): int $runServer runs the server until it stops; tests replace it */
    public function __construct(
        ?Preflight $preflight = null,
        ProjectLocator $locator = new ProjectLocator(),
        private readonly ?\Closure $runServer = null,
    ) {
        parent::__construct($preflight, $locator);
    }

    protected function configure(): void
    {
        $this
            ->addOption('host', null, InputOption::VALUE_REQUIRED, 'Address to listen on', '127.0.0.1')
            ->addOption('port', null, InputOption::VALUE_REQUIRED, 'Port to listen on', '8080');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $host = (string) $input->getOption('host');
        $port = filter_var($input->getOption('port'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]])
            ?: throw new InvalidOptionException('--port must be a whole number from 1 to 65535.');
        $this->lastDig(); // fails clearly when there is nothing to show

        // D18. The cwd is the router's folder, not the project, so the server's document root holds no project files.
        $router = (string) realpath(self::ROUTER);
        $process = new Process([PHP_BINARY, '-S', "{$host}:{$port}", $router], dirname($router), [
            'ARCHAEO_DB' => $this->project->dbPath,
            'ARCHAEO_ROOT' => $this->project->root, // the fossils screen reads archaeology.php
        ], null, null);

        $io = new SymfonyStyle($input, $output);
        if (!in_array($host, ['127.0.0.1', 'localhost', '::1'], true)) {
            $io->warning("Listening on {$host}: anyone on your network can see this project's age map.");
        }
        $io->writeln("Age map at <info>http://{$host}:{$port}</info>. Press Ctrl+C to stop.");

        return ($this->runServer ?? static function (Process $process, OutputInterface $output): int {
            return $process->run(static fn (string $type, string $buffer) => $output->write($buffer));
        })($process, $output);
    }
}
