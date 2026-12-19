<?php

declare(strict_types=1);

namespace CodeArchaeology\Tests\Project;

use CodeArchaeology\Project\Config;
use CodeArchaeology\Project\InvalidConfig;
use CodeArchaeology\Project\Preset;
use CodeArchaeology\Project\Project;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class ConfigTest extends TestCase
{
    private string $tmp;

    protected function setUp(): void
    {
        $this->tmp = (string) realpath(sys_get_temp_dir()) . '/archaeo-' . bin2hex(random_bytes(4));
        mkdir($this->tmp);
    }

    protected function tearDown(): void
    {
        (new Process(['rm', '-rf', $this->tmp]))->run();
    }

    public function testDefaultsWithoutConfigFile(): void
    {
        $config = Config::load(new Project($this->tmp));

        self::assertSame(['src'], $config->paths);
        self::assertSame(['vendor'], $config->exclude);
        self::assertSame(['*Test'], $config->entryPoints);
        self::assertSame(365, $config->fossilMinAgeDays);
        self::assertSame(3, $config->livingFossilMinYears);
        self::assertSame(5, $config->livingFossilMinRefs);
        self::assertSame(10, $config->erosionTopPercent);
    }

    public function testOverrideMergesOverDefaults(): void
    {
        $this->writeConfig("['paths' => ['src', 'app'], 'fossil_min_age_days' => 30]");

        $config = Config::load(new Project($this->tmp));

        self::assertSame(['src', 'app'], $config->paths);
        self::assertSame(30, $config->fossilMinAgeDays);
        self::assertSame(['vendor'], $config->exclude);
    }

    public function testPresetAddsItsEntryPointsToTheConfigsOwn(): void
    {
        $this->writeConfig("['preset' => 'laravel', 'entry_points' => ['App\\\\Legacy\\\\*']]");

        $config = Config::load(new Project($this->tmp));

        self::assertSame(Preset::Laravel, $config->preset);
        self::assertSame(['App\\Legacy\\*', ...Preset::Laravel->entryPoints()], $config->entryPoints);
        self::assertContains('*\\Policies\\*', $config->entryPoints);
    }

    public function testUnknownPresetListsTheKnownOnes(): void
    {
        $this->writeConfig("['preset' => 'rails']");

        $this->expectException(InvalidConfig::class);
        $this->expectExceptionMessage("'preset' must be null, 'laravel' or 'symfony', got 'rails'");

        Config::load(new Project($this->tmp));
    }

    public function testWrongTypeNamesTheKey(): void
    {
        $this->writeConfig("['paths' => 'src']");

        $this->expectException(InvalidConfig::class);
        $this->expectExceptionMessage("'paths' must be a list of strings, got string");

        Config::load(new Project($this->tmp));
    }

    public function testWrongIntegerType(): void
    {
        $this->writeConfig("['erosion_top_percent' => '10']");

        $this->expectException(InvalidConfig::class);
        $this->expectExceptionMessage("'erosion_top_percent' must be an integer between 1 and 100, got string");

        Config::load(new Project($this->tmp));
    }

    public function testUnknownKeyNamesTheKey(): void
    {
        $this->writeConfig("['entrypoints' => ['*Test']]");

        $this->expectException(InvalidConfig::class);
        $this->expectExceptionMessage("Unknown key 'entrypoints'");

        Config::load(new Project($this->tmp));
    }

    public function testNonArrayFile(): void
    {
        $this->writeConfig('null');

        $this->expectException(InvalidConfig::class);
        $this->expectExceptionMessage('must return an array, got null');

        Config::load(new Project($this->tmp));
    }

    private function writeConfig(string $expr): void
    {
        file_put_contents($this->tmp . '/archaeology.php', "<?php\n\nreturn {$expr};\n");
    }
}
