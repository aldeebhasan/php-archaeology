<?php

declare(strict_types=1);

namespace CodeArchaeology\Command;

use CodeArchaeology\Project\Preset;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'init', description: 'Create archaeology.php and the .archaeology/ folder in this project')]
final class InitCommand extends BaseCommand
{
    private const STUB = __DIR__ . '/../../resources/stubs/archaeology.php';
    private const IGNORE_LINE = '/.archaeology/';

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $project = $this->project;

        if (is_file($project->configPath)) {
            $output->writeln('archaeology.php already exists, left unchanged.');
        } else {
            $preset = Preset::detect((string) @file_get_contents($project->root . '/composer.json'));
            $stub = (string) file_get_contents(self::STUB);
            if ($preset !== null) {
                $stub = str_replace("'preset' => null,", "'preset' => '{$preset->value}',", $stub);
            }
            if (file_put_contents($project->configPath, $stub) === false) {
                throw new \RuntimeException("Could not write {$project->configPath}.");
            }
            $output->writeln('Created archaeology.php' . ($preset === null ? '' : " with the {$preset->value} preset"));
        }

        if (!is_dir($project->dataDir) && !mkdir($project->dataDir, 0777, true)) {
            throw new \RuntimeException("Could not create {$project->dataDir}.");
        }
        $output->writeln('Dig data goes to .archaeology/');

        $gitignore = $project->root . '/.gitignore';
        $content = is_file($gitignore) ? (string) file_get_contents($gitignore) : '';
        $lines = array_map(static fn (string $l): string => trim($l, " \t\r/"), explode("\n", $content));

        if (in_array('.archaeology', $lines, true)) {
            $output->writeln('.archaeology/ is already in .gitignore');
        } else {
            $prefix = $content === '' || str_ends_with($content, "\n") ? '' : "\n";
            if (file_put_contents($gitignore, $prefix . self::IGNORE_LINE . "\n", FILE_APPEND) === false) {
                throw new \RuntimeException("Could not update {$gitignore}.");
            }
            $output->writeln('Added ' . self::IGNORE_LINE . ' to .gitignore');
        }

        return Command::SUCCESS;
    }
}
