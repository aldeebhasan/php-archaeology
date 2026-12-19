<?php

declare(strict_types=1);

namespace CodeArchaeology\Project;

/** The user's archaeology.php merged over the defaults (roadmap §3). Untrusted input: every key is checked. */
final readonly class Config
{
    private const DEFAULTS = [
        'paths' => ['src'],
        'exclude' => ['vendor'],
        'entry_points' => ['*Test'],
        'preset' => null,
        'fossil_min_age_days' => 365,
        'living_fossil_min_years' => 3,
        'living_fossil_min_refs' => 5,
        'erosion_top_percent' => 10,
    ];

    /**
     * @param list<string> $paths
     * @param list<string> $exclude
     * @param list<string> $entryPoints the config's own patterns plus the preset's (D29)
     */
    private function __construct(
        public array $paths,
        public array $exclude,
        public array $entryPoints,
        public int $fossilMinAgeDays,
        public int $livingFossilMinYears,
        public int $livingFossilMinRefs,
        public int $erosionTopPercent,
        public ?Preset $preset,
    ) {
    }

    /** @throws InvalidConfig */
    public static function load(Project $project): self
    {
        $file = $project->configPath;
        $user = [];

        if (is_file($file)) {
            $user = (static fn (): mixed => require $file)();
            if (!is_array($user)) {
                throw new InvalidConfig("{$file} must return an array, got " . get_debug_type($user) . '.');
            }
        }

        foreach (array_keys($user) as $key) {
            if (!array_key_exists($key, self::DEFAULTS)) {
                throw new InvalidConfig("Unknown key '{$key}' in {$file}. Known keys: " . implode(', ', array_keys(self::DEFAULTS)) . '.');
            }
        }

        $c = $user + self::DEFAULTS;
        $preset = self::preset($c, $file);

        return new self(
            self::stringList($c, 'paths', $file),
            self::stringList($c, 'exclude', $file),
            [...self::stringList($c, 'entry_points', $file), ...($preset?->entryPoints() ?? [])],
            self::int($c, 'fossil_min_age_days', $file, 0),
            self::int($c, 'living_fossil_min_years', $file, 0),
            self::int($c, 'living_fossil_min_refs', $file, 0),
            self::int($c, 'erosion_top_percent', $file, 1, 100),
            $preset,
        );
    }

    /** @param array<mixed> $c */
    private static function preset(array $c, string $file): ?Preset
    {
        $value = $c['preset'];
        if ($value === null) {
            return null;
        }

        return (is_string($value) ? Preset::tryFrom($value) : null) ?? throw new InvalidConfig(sprintf(
            "'preset' must be null, %s, got %s in %s.",
            implode(' or ', array_map(static fn (Preset $p): string => "'{$p->value}'", Preset::cases())),
            is_string($value) ? "'{$value}'" : get_debug_type($value),
            $file,
        ));
    }

    /**
     * @param array<mixed> $c
     * @return list<string>
     */
    private static function stringList(array $c, string $key, string $file): array
    {
        $value = $c[$key];
        if (!is_array($value) || !array_is_list($value) || array_filter($value, 'is_string') !== $value) {
            throw new InvalidConfig("'{$key}' must be a list of strings, got " . get_debug_type($value) . " in {$file}.");
        }

        /** @var list<string> $value */
        return $value;
    }

    /** @param array<mixed> $c */
    private static function int(array $c, string $key, string $file, int $min, ?int $max = null): int
    {
        $value = $c[$key];
        if (!is_int($value) || $value < $min || ($max !== null && $value > $max)) {
            $range = $max === null ? "of at least {$min}" : "between {$min} and {$max}";
            $got = is_int($value) ? (string) $value : get_debug_type($value);
            throw new InvalidConfig("'{$key}' must be an integer {$range}, got {$got} in {$file}.");
        }

        return $value;
    }
}
