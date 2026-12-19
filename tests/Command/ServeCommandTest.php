<?php

declare(strict_types=1);

namespace CodeArchaeology\Tests\Command;

use CodeArchaeology\Command\ServeCommand;
use CodeArchaeology\Tests\Support\GitRepoBuilder;
use CodeArchaeology\Tests\Support\Scenarios;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Process\Process;

final class ServeCommandTest extends TestCase
{
    private string $repo;
    private string $cwd;
    private ?Process $started = null;

    protected function setUp(): void
    {
        $this->repo = Scenarios::acme();
        Scenarios::dig($this->repo);
        $this->cwd = (string) getcwd();
        chdir($this->repo);
    }

    protected function tearDown(): void
    {
        chdir($this->cwd);
        GitRepoBuilder::remove($this->repo);
    }

    public function testStartsTheBuiltInServerWithTheRouter(): void
    {
        $display = $this->serve(['--port' => '9001']);

        $router = (string) realpath(__DIR__ . '/../../resources/web/index.php');
        self::assertNotNull($this->started);
        self::assertSame((new Process([PHP_BINARY, '-S', '127.0.0.1:9001', $router]))->getCommandLine(), $this->started->getCommandLine());
        self::assertSame(
            ['ARCHAEO_DB' => realpath($this->repo) . '/.archaeology/dig.sqlite', 'ARCHAEO_ROOT' => realpath($this->repo)],
            $this->started->getEnv(),
        );
        self::assertSame(dirname($router), $this->started->getWorkingDirectory());
        self::assertNull($this->started->getTimeout());
        self::assertStringContainsString('http://127.0.0.1:9001', $display);
        self::assertStringNotContainsString('network', $display);
    }

    public function testWarnsWhenListeningBeyondLocalhost(): void
    {
        self::assertStringContainsString('network', $this->serve(['--host' => '0.0.0.0']));
    }

    public function testRejectsABadPort(): void
    {
        $this->expectException(InvalidOptionException::class);
        $this->serve(['--port' => '70000']);
    }

    /** @param array<string, string> $options */
    private function serve(array $options): string
    {
        $tester = new CommandTester(new ServeCommand(runServer: function (Process $process): int {
            $this->started = $process;

            return 0;
        }));
        $tester->execute($options);

        return $tester->getDisplay();
    }
}
