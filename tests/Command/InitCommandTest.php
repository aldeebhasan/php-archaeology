<?php

declare(strict_types=1);

namespace CodeArchaeology\Tests\Command;

use CodeArchaeology\Command\InitCommand;
use CodeArchaeology\Project\Config;
use CodeArchaeology\Project\Preset;
use CodeArchaeology\Project\Project;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Process\Process;

final class InitCommandTest extends TestCase
{
    private string $tmp;
    private string $cwd;

    protected function setUp(): void
    {
        $this->tmp = (string) realpath(sys_get_temp_dir()) . '/archaeo-' . bin2hex(random_bytes(4));
        mkdir($this->tmp);
        file_put_contents($this->tmp . '/composer.json', '{}');
        (new Process(['git', 'init', '--quiet'], $this->tmp))->mustRun();

        // BaseCommand locates the project from the cwd
        $this->cwd = (string) getcwd();
        chdir($this->tmp);
    }

    protected function tearDown(): void
    {
        chdir($this->cwd);
        (new Process(['rm', '-rf', $this->tmp]))->run();
    }

    public function testRunningTwiceGivesTheSameResult(): void
    {
        file_put_contents($this->tmp . '/.gitignore', '/node_modules');

        $first = $this->runInit();
        $afterFirst = [
            file_get_contents($this->tmp . '/archaeology.php'),
            file_get_contents($this->tmp . '/.gitignore'),
        ];
        $second = $this->runInit();

        self::assertDirectoryExists($this->tmp . '/.archaeology');
        self::assertSame("/node_modules\n/.archaeology/\n", $afterFirst[1]);
        self::assertSame($afterFirst, [
            file_get_contents($this->tmp . '/archaeology.php'),
            file_get_contents($this->tmp . '/.gitignore'),
        ]);
        self::assertStringContainsString('Created archaeology.php', $first);
        self::assertStringContainsString('archaeology.php already exists, left unchanged', $second);

        // the stub must pass our own validation
        Config::load(new Project($this->tmp));
    }

    public function testPicksThePresetFromComposerJson(): void
    {
        file_put_contents($this->tmp . '/composer.json', '{"require": {"laravel/framework": "^11.0"}}');

        self::assertStringContainsString('Created archaeology.php with the laravel preset', $this->runInit());
        self::assertSame(Preset::Laravel, Config::load(new Project($this->tmp))->preset);
    }

    public function testNoFrameworkMeansNoPreset(): void
    {
        $this->runInit();

        self::assertNull(Config::load(new Project($this->tmp))->preset);
    }

    public function testLeavesExistingConfigUntouched(): void
    {
        file_put_contents($this->tmp . '/archaeology.php', "<?php return ['paths' => ['lib']];\n");

        $this->runInit();

        self::assertSame("<?php return ['paths' => ['lib']];\n", file_get_contents($this->tmp . '/archaeology.php'));
    }

    public function testCreatesGitignoreWhenMissing(): void
    {
        $this->runInit();

        self::assertSame("/.archaeology/\n", file_get_contents($this->tmp . '/.gitignore'));
    }

    public function testRecognisesAnExistingIgnoreEntryWithoutSlashes(): void
    {
        file_put_contents($this->tmp . '/.gitignore', ".archaeology\n");

        $this->runInit();

        self::assertSame(".archaeology\n", file_get_contents($this->tmp . '/.gitignore'));
    }

    private function runInit(): string
    {
        $tester = new CommandTester(new InitCommand());
        $tester->execute([]);
        $tester->assertCommandIsSuccessful();

        return $tester->getDisplay();
    }
}
