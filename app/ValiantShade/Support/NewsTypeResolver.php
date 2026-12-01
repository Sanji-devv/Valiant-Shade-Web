<?php

namespace App\ValiantShade\Support;

class NewsTypeResolver
{
    public static function guildFilterKey(?string $newsType, ?string $category): string
    {
        return match (self::normalize($newsType, $category)) {
            'death_memorial' => 'casualties',
            'gossip_whispers' => 'rumors',
            'assassination_treason' => 'assassination',
            'expedition_reports' => 'expedition',
            'guild_news' => 'council',
            default => 'general',
        };
    }

    public static function normalize(?string $newsType, ?string $fallbackCategory = null): string
    {
        $types = config('news.types', []);
        if ($newsType !== null && $newsType !== '') {
            if (isset($types[$newsType])) {
                return $newsType;
            }

            foreach (self::aliases() as $aliases) {
                if (isset($aliases[$newsType]) && isset($types[$aliases[$newsType]])) {
                    return (string) $aliases[$newsType];
                }
            }
        }

        return self::fromCategory((string) $fallbackCategory);
    }

    /**
     * @return array<int, string>
     */
    public static function keysForFilter(string $canonicalType): array
    {
        $keys = [$canonicalType];

        foreach (self::aliases() as $aliases) {
            foreach ($aliases as $oldKey => $target) {
                if ($target === $canonicalType) {
                    $keys[] = (string) $oldKey;
                }
            }
        }

        return array_values(array_unique($keys));
    }

    /**
     * @return array<int, string>
     */
    public static function categoryValuesForFilter(string $canonicalType): array
    {
        $values = [];
        foreach (config('news.category_aliases', []) as $category => $target) {
            if ($target === $canonicalType) {
                $values[] = (string) $category;
            }
        }

        return array_values(array_unique($values));
    }

    /**
     * @return array<int, string>
     */
    public static function knownKeys(): array
    {
        return array_values(array_unique(array_merge(
            array_keys(config('news.types', [])),
            ...array_map('array_keys', self::aliases()),
        )));
    }

    public static function fromCategory(string $category): string
    {
        $category = mb_strtolower($category);

        if (str_contains($category, 'suikast') || str_contains($category, 'ihanet') || str_contains($category, 'assassination')) {
            return 'assassination_treason';
        }

        if (str_contains($category, 'ölüm') || str_contains($category, 'anma') || str_contains($category, 'şehit') || str_contains($category, 'kayıp') || str_contains($category, 'death') || str_contains($category, 'memorial')) {
            return 'death_memorial';
        }

        if (str_contains($category, 'sefer') || str_contains($category, 'görev') || str_contains($category, 'zafer') || str_contains($category, 'expedition')) {
            return 'expedition_reports';
        }

        if (str_contains($category, 'gizem') || str_contains($category, 'kehanet') || str_contains($category, 'mystery')) {
            return 'mystery_prophecy';
        }

        if (str_contains($category, 'söylenti') || str_contains($category, 'dedikodu') || str_contains($category, 'fısıltı') || str_contains($category, 'skandal') || str_contains($category, 'uyarı') || str_contains($category, 'rumor') || str_contains($category, 'gossip')) {
            return 'gossip_whispers';
        }

        if (str_contains($category, 'kraliyet') || str_contains($category, 'royal')) {
            return 'royal_news';
        }

        if (str_contains($category, 'lonca') || str_contains($category, 'guild') || str_contains($category, 'meclis') || str_contains($category, 'council') || str_contains($category, 'hazine') || str_contains($category, 'ödenek')) {
            return 'guild_news';
        }

        return 'local_news';
    }

    public static function label(?string $newsType, ?string $fallbackCategory = null): string
    {
        $resolved = self::normalize($newsType, $fallbackCategory);
        $types = config('news.types', []);
        if (isset($types[$resolved]['label'])) {
            return (string) $types[$resolved]['label'];
        }

        return $fallbackCategory ?: 'Yerel Haberler';
    }

    /**
     * @return array<int, array<string, string>>
     */
    private static function aliases(): array
    {
        return [
            config('news.type_aliases', []),
            config('news.category_aliases', []),
        ];
    }
}
