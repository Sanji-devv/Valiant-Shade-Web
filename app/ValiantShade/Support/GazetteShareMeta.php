<?php

namespace App\ValiantShade\Support;

use App\Support\PublicNewsPaths;
use Illuminate\Http\Request;

final class GazetteShareMeta
{
    /**
     * @return array{title: string, description: string, image: string, url: string, type: string, image_alt: string}
     */
    public static function forRequest(Request $request, ?array $article = null): array
    {
        $brandTitle = (string) config('gazette.title', 'Lağımdan Sesler');
        $tagline = (string) config('gazette.tagline', '');
        $crestPath = (string) config('gazette.crest', 'static/valiant-shade/assets/img/gazete/icon/lagimdan-sesler-icon.jpg');
        $defaultImage = self::absolutePublicUrl($crestPath);
        $defaultDescription = GazetteTypography::scrub($tagline) ?: 'Kraliyet ve lonca dedikoduları, han fısıltıları ve taşra ihbarları.';

        $routeSlug = $request->route('slug');
        $haberId = (int) $request->query('haber', 0);
        $news = app(\App\ValiantShade\Services\PublicNewsService::class);
        if ($article === null && is_string($routeSlug) && $routeSlug !== '') {
            $article = $news->findPublishedBySlug($routeSlug);
        }
        if ($article === null && $haberId > 0) {
            $article = $news->findPublished($haberId);
        }

        if (is_array($article) && ($article['title'] ?? '') !== '') {
            $title = (string) $article['title'];
            $description = self::excerptFromArticle($article);
            $imageSource = $article['image_url'] ?? $article['image_asset'] ?? $defaultImage;
            $image = self::normalizeShareImage((string) $imageSource);
            $url = self::shareUrl($request, $article);

            return [
                'title' => "{$title} · {$brandTitle}",
                'description' => $description,
                'image' => $image,
                'url' => $url,
                'type' => 'article',
                'image_alt' => $title,
            ];
        }

        $suffix = (string) config('seo.gazette.title_suffix', config('seo.site_name', 'Valiant Shade'));

        return [
            'title' => "{$brandTitle} · {$suffix}",
            'description' => $defaultDescription,
            'image' => $defaultImage,
            'url' => self::shareUrl($request),
            'type' => 'website',
            'image_alt' => $brandTitle,
        ];
    }

    public static function siteRoot(): string
    {
        $appUrl = (string) config('app.url', 'http://localhost');
        $scheme = parse_url($appUrl, PHP_URL_SCHEME) ?: 'https';
        $port = parse_url($appUrl, PHP_URL_PORT);
        $host = (string) config('gazette.domain', parse_url($appUrl, PHP_URL_HOST) ?: 'localhost');
        $portSuffix = ($port && ! in_array((int) $port, [80, 443], true)) ? ":{$port}" : '';

        return "{$scheme}://{$host}{$portSuffix}";
    }

    private static function isSiteHost(string $host): bool
    {
        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
        $gazetteHost = parse_url('//'.ltrim((string) config('gazette.domain'), '/'), PHP_URL_HOST);

        return in_array($host, array_map(
            static fn ($value) => strtolower((string) $value),
            array_filter([$appHost, $gazetteHost]),
        ), true);
    }

    private static function absolutePublicUrlFallback(string $pathOrUrl): string
    {
        $path = '/'.ltrim(str_replace('\\', '/', $pathOrUrl), '/');

        return rtrim(self::siteRoot(), '/').$path;
    }

    public static function isAllowedReturnUrl(string $url): bool
    {
        if ($url === '' || ! filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }

        $allowedRoots = array_unique(array_filter([
            rtrim((string) config('app.url'), '/'),
            rtrim(self::siteRoot(), '/'),
        ]));

        foreach ($allowedRoots as $root) {
            if (str_starts_with($url, $root)) {
                return true;
            }
        }

        return false;
    }

    public static function absolutePublicUrl(string $pathOrUrl): string
    {
        return self::normalizeShareImage($pathOrUrl);
    }

    public static function normalizeShareImage(string $imageAsset): string
    {
        $imageAsset = GazetteImageUrl::resolve($imageAsset);
        $parts = parse_url($imageAsset);
        if ($parts === false) {
            return self::absolutePublicUrlFallback($imageAsset);
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($host !== '' && ! self::isSiteHost($host)) {
            return $imageAsset;
        }

        $path = $parts['path'] ?? null;
        if (is_string($path) && $path !== '') {
            $query = isset($parts['query']) ? '?'.$parts['query'] : '';

            return rtrim(self::siteRoot(), '/').$path.$query;
        }

        return self::absolutePublicUrlFallback($imageAsset);
    }

    /**
     * @param  array<string, mixed>|null  $article
     */
    public static function shareUrl(Request $request, ?array $article = null): string
    {
        $root = rtrim(self::siteRoot(), '/');
        $slug = is_array($article) ? trim((string) ($article['slug'] ?? '')) : '';
        if ($slug !== '' && NewsSlug::isValidFormat($slug)) {
            return $root.PublicNewsPaths::gazetteArticlePath($slug);
        }

        $issue = $request->route('issue');
        $sheet = $request->route('sheet');
        if (is_string($issue) && is_string($sheet)) {
            return $root.'/sayi/'.$issue.'/yaprak/'.$sheet;
        }

        $issue = $request->query('sayi');
        $sheet = $request->query('yaprak', '1');
        if ($request->query('gorunum') !== 'stream'
            && ! $request->query('yayin')
            && ! $request->query('haber')
            && is_string($issue) && preg_match('/^[1-9][0-9]*(?:\.[1-9][0-9]*)?$/D', $issue)
            && is_string($sheet) && preg_match('/^[1-9][0-9]*$/D', $sheet)) {
            return $root.'/sayi/'.$issue.'/yaprak/'.$sheet;
        }

        $query = [];
        $gorunum = $request->query('gorunum');
        if ($gorunum !== null && $gorunum !== '') {
            $query['gorunum'] = $gorunum;
        }
        if ($query === []) {
            return $root.'/';
        }

        return $root.'/?'.http_build_query($query);
    }

    /**
     * @param  array<string, mixed>  $article
     */
    public static function excerptFromArticle(array $article, int $max = 200): string
    {
        $raw = (string) ($article['full_story'] ?? $article['description'] ?? '');
        $plain = trim(preg_replace('/\s+/u', ' ', strip_tags($raw)) ?? '');
        $plain = GazetteTypography::scrub($plain) ?? '';

        if ($plain === '') {
            $plain = (string) ($article['title'] ?? '');
        }

        $loc = trim((string) ($article['location_badge'] ?? ''));
        if ($loc !== '' && ! str_contains($plain, $loc)) {
            $plain = "{$loc} · {$plain}";
        }

        if (mb_strlen($plain) <= $max) {
            return $plain;
        }

        return rtrim(mb_substr($plain, 0, max(1, $max - 1))).'…';
    }
}
