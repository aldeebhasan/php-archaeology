<?php

declare(strict_types=1);

namespace CodeArchaeology\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'init', description: 'Create archaeology.php and the .archaeology/ folder in this project')]
final class InitCommand extends BaseCommand
{
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // shortcut: only prints the root until 1.6 (real init) lands
        $output->writeln('Dig site: ' . $this->project->root);

        return Command::SUCCESS;
    }
}
