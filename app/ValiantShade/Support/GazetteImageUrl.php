<?php

namespace App\ValiantShade\Support;

use Illuminate\Support\Facades\Log;

final class GazetteImageUrl
{
    private const DEFAULT_PATH = 'static/valiant-shade/assets/img/gazete/title/dragon_quest.jpg';

    public static function resolve(?string $source): string
    {
        $source = trim((string) $source);
        if ($source === '') {
            return self::assetPath(self::fallbackPath());
        }

        $parts = parse_url($source);
        if ($parts === false) {
            return self::fallbackForInvalidPath($source);
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        $isAbsoluteUrl = isset($parts['scheme']) || str_starts_with($source, '//');
        $path = (string) ($parts['path'] ?? '');
        $query = isset($parts['query']) ? '?'.$parts['query'] : '';

        if (isset($parts['scheme']) && ! in_array(strtolower((string) $parts['scheme']), ['http', 'https'], true)) {
            return self::fallbackForInvalidPath($source);
        }

        if ($isAbsoluteUrl && $host !== '' && ! self::isLocalHost($host)) {
            $normalized = self::normalizePath($path);
            $alias = $normalized !== null ? self::legacyAlias($normalized) : null;

            return $alias !== null
                ? self::assetPath($alias, $query)
                : $source;
        }

        if ($isAbsoluteUrl && $host === '' && str_starts_with($source, '//')) {
            return $source;
        }

        $normalized = self::normalizePath($path);
        if ($normalized === null) {
            return self::fallbackForInvalidPath($source);
        }

        $resolved = self::legacyAlias($normalized) ?? $normalized;
        if (self::publicFileExists($resolved)) {
            return self::assetPath($resolved, $query);
        }

        Log::warning('Gazette image path not found; using fallback image.', [
            'source' => $source,
            'resolved_path' => $resolved,
        ]);

        return self::assetPath(self::fallbackPath());
    }

    public static function resolveLegacyPath(string $filename): ?string
    {
        $path = self::normalizePath('static/valiant-shade/assets/img/news/'.$filename);
        if ($path === null) {
            return null;
        }

        $resolved = self::legacyAlias($path) ?? $path;

        return self::publicFileExists($resolved) ? $resolved : null;
    }

    private static function normalizePath(string $path): ?string
    {
        $path = rawurldecode(str_replace('\\', '/', trim($path)));
        $path = preg_replace('#/+#', '/', ltrim($path, '/')) ?? '';

        if ($path === '' || preg_match('#(^|/)\.\.?(/|$)#', $path) || preg_match('/^[a-z]:/i', $path)) {
            return null;
        }

        if (str_starts_with($path, 'storage/app/public/')) {
            $path = 'storage/'.substr($path, strlen('storage/app/public/'));
        } elseif (str_starts_with($path, 'public/storage/')) {
            $path = 'storage/'.substr($path, strlen('public/storage/'));
        } elseif (str_starts_with($path, 'public/')) {
            $path = substr($path, strlen('public/'));
        }

        if (str_starts_with($path, 'assets/img/news/')) {
            $path = 'static/valiant-shade/'.$path;
        } elseif (str_starts_with($path, 'news/')) {
            $path = 'static/valiant-shade/assets/img/'.$path;
        }

        return $path;
    }

    private static function legacyAlias(string $path): ?string
    {
        $aliases = config('gazette.legacy_image_path_aliases', []);
        foreach ($aliases as $legacyPath => $currentPath) {
            $normalizedLegacyPath = self::normalizePath((string) $legacyPath);
            if ($normalizedLegacyPath !== null && strcasecmp($path, $normalizedLegacyPath) === 0) {
                $normalizedCurrentPath = self::normalizePath((string) $currentPath);

                return $normalizedCurrentPath;
            }
        }

        return null;
    }

    private static function publicFileExists(string $path): bool
    {
        return is_file(public_path($path));
    }

    private static function fallbackPath(): string
    {
        $configured = self::normalizePath((string) config('gazette.fallback_news_image', self::DEFAULT_PATH));
        $fallback = $configured ?? self::DEFAULT_PATH;

        return self::publicFileExists($fallback) ? $fallback : self::DEFAULT_PATH;
    }

    private static function fallbackForInvalidPath(string $source): string
    {
        Log::warning('Invalid gazette image path; using fallback image.', ['source' => $source]);

        return self::assetPath(self::fallbackPath());
    }

    private static function assetPath(string $path, string $query = ''): string
    {
        return asset(WebpImage::prefer($path).$query);
    }

    private static function isLocalHost(string $host): bool
    {
        $hosts = [
            parse_url((string) config('app.url'), PHP_URL_HOST),
            parse_url('//'.ltrim((string) config('gazette.domain'), '/'), PHP_URL_HOST),
            ...array_map(
                static fn (string $domain) => parse_url('//'.ltrim($domain, '/'), PHP_URL_HOST),
                (array) config('gazette.alias_domains', []),
            ),
        ];

        return in_array($host, array_map(static fn ($value) => strtolower((string) $value), array_filter($hosts)), true);
    }
}
