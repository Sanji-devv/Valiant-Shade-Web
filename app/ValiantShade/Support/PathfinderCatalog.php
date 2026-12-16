<?php

namespace App\ValiantShade\Support;

/**
 * Pathfinder class and race catalogs (config/enums), looked up by key or by display name.
 */
final class PathfinderCatalog
{
    /** @var array<string, array<string, array<string, mixed>>> */
    private static array $files = [];

    /** @return array<string, array<string, mixed>> */
    public static function classes(): array
    {
        return self::load('classes.php');
    }

    /** @return array<string, array<string, mixed>> */
    public static function races(): array
    {
        return self::load('races.php');
    }

    /** Catalog key of a class ("Vampire Hunter" => "vampire_hunter"), or null when it is not listed. */
    public static function classKey(?string $value): ?string
    {
        return self::find(self::classes(), $value);
    }

    /** Catalog name of a class; a class that is not listed is returned unchanged. */
    public static function className(string $value): string
    {
        $key = self::classKey($value);

        return $key === null ? trim($value) : (string) (self::classes()[$key]['name'] ?? $value);
    }

    /** Catalog name of a race; a race that is not listed is returned unchanged. */
    public static function raceName(string $value): string
    {
        $key = self::find(self::races(), $value);

        return $key === null ? trim($value) : (string) (self::races()[$key]['name'] ?? $value);
    }

    /**
     * Size and land speed of a race. The catalog stores some of them as prose.
     *
     * @return array{size: string, speed: int}
     */
    public static function raceTraits(string $value): array
    {
        $race = self::races()[self::find(self::races(), $value) ?? ''] ?? [];
        preg_match('/\b(Colossal|Gargantuan|Huge|Large|Medium|Small|Tiny|Diminutive|Fine)\b/', (string) ($race['size'] ?? ''), $size);
        $text = (string) ($race['speed'] ?? '');
        preg_match('/(\d+)\s*(?:ft|feet)/', $text, $speed);
        // "Normal; +10 ft." is a bonus on top of the normal 30 ft.
        $normal = str_starts_with($text, 'Normal') ? 30 : 0;

        return ['size' => $size[1] ?? 'Medium', 'speed' => ($normal + (int) ($speed[1] ?? 0)) ?: 30];
    }

    /** @return array<string, array{size: string, speed: int}> Keyed by race name. */
    public static function allRaceTraits(): array
    {
        return collect(self::races())
            ->mapWithKeys(fn (array $race, string $key) => [$race['name'] ?? $key => self::raceTraits($key)])->all();
    }

    private static function find(array $catalog, ?string $value): ?string
    {
        $wanted = self::normalize((string) $value);
        if ($wanted === '') {
            return null;
        }
        foreach ($catalog as $key => $row) {
            if (self::normalize((string) $key) === $wanted || self::normalize((string) ($row['name'] ?? '')) === $wanted) {
                return (string) $key;
            }
        }

        return null;
    }

    private static function normalize(string $value): string
    {
        return trim((string) preg_replace('/[\s_\-]+/u', ' ', mb_strtolower($value)));
    }

    private static function load(string $file): array
    {
        return self::$files[$file] ??= is_file($path = config_path('enums/'.$file)) ? require $path : [];
    }
}
