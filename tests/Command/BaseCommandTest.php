<?php

declare(strict_types=1);

namespace CodeArchaeology\Tests\Command;

use CodeArchaeology\Command\InitCommand;
use CodeArchaeology\Project\Preflight;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\ApplicationTester;

final class BaseCommandTest extends TestCase
{
    public function testFailingPreflightShowsEveryMessageAndFails(): void
    {
        $preflight = new Preflight([
            'Fake check one failed.' => static fn (): bool => false,
            'Fake check two failed.' => static fn (): bool => false,
            'Never shown.' => static fn (): bool => true,
        ]);

        $app = new Application();
        $app->setAutoExit(false);
        $app->addCommands([new InitCommand($preflight)]);
        $tester = new ApplicationTester($app);

        $status = $tester->run(['command' => 'init']);
        $display = $tester->getDisplay();

        self::assertNotSame(0, $status);
        self::assertStringContainsString('Fake check one failed.', $display);
        self::assertStringContainsString('Fake check two failed.', $display);
        self::assertStringNotContainsString('Never shown.', $display);
    }

    public function testStandardChecksPassHere(): void
    {
        $this->expectNotToPerformAssertions();

        Preflight::standard()->run();
    }
}
