<?php

declare(strict_types=1);

namespace CodeArchaeology\Command;

use CodeArchaeology\Project\Preflight;
use CodeArchaeology\Project\Project;
use CodeArchaeology\Project\ProjectLocator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** A command that works on the dig site. `list` and `help` don't extend this, so they run anywhere. */
abstract class BaseCommand extends Command
{
    protected Project $project;

    public function __construct(
        private readonly ?Preflight $preflight = null,
        private readonly ProjectLocator $locator = new ProjectLocator(),
    ) {
        parent::__construct();
    }

    protected function initialize(InputInterface $input, OutputInterface $output): void
    {
        ($this->preflight ?? Preflight::standard())->run();
        $this->project = $this->locator->locate((string) getcwd());
    }
}
