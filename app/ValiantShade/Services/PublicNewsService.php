<?php

namespace App\ValiantShade\Services;

use App\Models\News;
use App\Support\PublicNewsPaths;
use App\Support\PublicSiteUrls;
use App\ValiantShade\Http\Controllers\NewsController;
use App\ValiantShade\Support\GazetteTypography;
use App\ValiantShade\Support\NewsEngagement;
use App\ValiantShade\Support\NewsPublication;
use App\ValiantShade\Support\NewsStats;
use App\ValiantShade\Support\NewsTypeResolver;
use App\ValiantShade\Support\WorldCalendar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PublicNewsService
{
    public function cacheTtl(): int
    {
        return max(60, (int) config('news.public_cache_ttl', 300));
    }

    public function bumpCacheVersion(): void
    {
        Cache::lock('public.news.cache_version.lock', 10)->block(5, function (): void {
            $next = (int) Cache::get('public.news.cache_version', 0) + 1;
            Cache::put('public.news.cache_version', $next, now()->addYear());
        });
    }

    public function invalidatePublicFeed(): void
    {
        $this->bumpCacheVersion();
    }

    protected function cacheKey(string $suffix): string
    {
        $version = (int) Cache::get('public.news.cache_version', 1);
        $typeSchema = md5(serialize([
            config('news.types', []),
            config('news.type_aliases', []),
            config('news.category_aliases', []),
        ]));

        return "public.news.v{$version}.types.{$typeSchema}.{$suffix}";
    }

    /**
     * @return Collection<int, News|object>
     */
    public function publishedSource(): Collection
    {
        $dbNews = $this->publishedQuery()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        if ($dbNews->isNotEmpty()) {
            return $this->sortNewestFirst($dbNews);
        }

        return $this->sortNewestFirst(
            NewsController::getNewsData()->where('is_active', true)
        );
    }

    /**
     * @param  Collection<int, News|object>  $items
     * @return Collection<int, News|object>
     */
    protected function sortNewestFirst(Collection $items): Collection
    {
        return $items
            ->sort(function ($a, $b) {
                $timeCompare = $this->recencyTimestamp($b) <=> $this->recencyTimestamp($a);
                if ($timeCompare !== 0) {
                    return $timeCompare;
                }

                return ((int) ($b->id ?? 0)) <=> ((int) ($a->id ?? 0));
            })
            ->values();
    }

    /**
     * @param  Collection<int, News>  $items
     * @return Collection<int, News>
     */
    protected function sortForGazetteIssue(Collection $items): Collection
    {
        return $items
            ->sort(function (News $a, News $b) {
                $rankCompare = $this->gazetteLayoutRank($a) <=> $this->gazetteLayoutRank($b);
                if ($rankCompare !== 0) {
                    return $rankCompare;
                }

                $orderCompare = (int) ($b->order ?? 0) <=> (int) ($a->order ?? 0);
                if ($orderCompare !== 0) {
                    return $orderCompare;
                }

                return $this->recencyTimestamp($b) <=> $this->recencyTimestamp($a);
            })
            ->values();
    }

    protected function gazetteLayoutRank(News $item): int
    {
        $stats = is_array($item->stats) ? $item->stats : [];
        if (isset($stats['gazette_rank'])) {
            return (int) $stats['gazette_rank'];
        }

        if ($item->is_breaking) {
            return 0;
        }

        return 500;
    }

    protected function recencyTimestamp(mixed $item): int
    {
        if (isset($item->created_at) && $item->created_at) {
            if ($item->created_at instanceof \DateTimeInterface) {
                return $item->created_at->getTimestamp();
            }

            $parsed = strtotime((string) $item->created_at);

            return $parsed !== false ? $parsed : 0;
        }

        // Statik/demo haberlerde düşük order = daha yeni içerik
        $order = (int) ($item->order ?? (int) ($item->id ?? 0));

        return 1_000_000 - $order;
    }

    public function transformItem(mixed $item): array
    {
        $newsType = NewsTypeResolver::normalize($item->news_type ?? null, (string) ($item->category ?? ''));
        $typeConfig = config("news.types.{$newsType}", config('news.types.local_news'));

        $imageAsset = $item->image_asset ?? asset('static/valiant-shade/assets/img/gazete/title/dragon_quest.jpg');

        $createdAt = null;
        if (isset($item->created_at) && $item->created_at instanceof \DateTimeInterface) {
            $createdAt = $item->created_at;
        }
        $worldDate = WorldCalendar::formatNewsStamp($createdAt);
        $worldParts = WorldCalendar::fromDateTime($createdAt);
        $statsArray = is_array($item->stats ?? null) ? $item->stats : [];
        $gazetteSlotKind = NewsStats::gazetteSlotKind($statsArray);
        $gazettePlacementLabel = match ($gazetteSlotKind) {
            'lead' => 'Manşet',
            'corner' => 'Köşe yazısı',
            'flash' => 'Sıcak haber',
            'brief' => 'Kapak haberi',
            default => 'Haber',
        };

        $slug = filled($item->slug ?? null) ? (string) $item->slug : null;

        return [
            'id' => (int) $item->id,
            'slug' => $slug ?? '',
            'canonical_url' => $slug ? PublicSiteUrls::gazetteArticle($slug) : null,
            'canonical_path' => $slug ? PublicNewsPaths::gazetteArticlePath($slug) : null,
            'title' => GazetteTypography::scrub((string) $item->title) ?? '',
            'category' => GazetteTypography::scrub((string) ($item->category ?? $typeConfig['label'])) ?? '',
            'news_type' => $newsType,
            'news_type_label' => $typeConfig['label'],
            'badge_color' => $item->badge_color ?? $typeConfig['badge_color'],
            'date_text' => GazetteTypography::scrub($item->date_text ?? null),
            'published_date' => GazetteTypography::scrub($item->published_date ?? $item->date_text ?? null),
            'world_date_text' => GazetteTypography::scrub($worldDate ?? $item->date_text ?? null),
            'world_date' => $worldParts,
            'read_time' => GazetteTypography::scrub($item->read_time ?? '3 dk okuma') ?? '3 dk okuma',
            'description' => GazetteTypography::scrub((string) ($item->description ?? '')) ?? '',
            'full_story' => NewsPublication::isGnome($item) && filled($item->full_story ?? null)
                ? (string) $item->full_story
                : GazetteTypography::scrub($item->full_story ?? null),
            'deck_line' => GazetteTypography::scrub($item->testimony ?? null),
            'testimony' => GazetteTypography::scrub($item->testimony ?? null),
            'image_url' => $item->image_url ?? null,
            'image_asset' => $imageAsset,
            'has_custom_gazette_image' => $this->hasCustomGazetteImage($item),
            'stats' => $item->stats ?? [],
            'location_badge' => $this->sanitizePublicLocationBadge($item->location_badge ?? null),
            'author' => GazetteTypography::scrub($item->author ?? 'Gazete Muhabiri') ?? 'Gazete Muhabiri',
            'author_role' => $this->sanitizePublicAuthorRole($item),
            'is_breaking' => (bool) ($item->is_breaking ?? false),
            'views_count' => (int) ($item->views_count ?? 0),
            'engagement' => NewsEngagement::metrics(is_array($item->stats ?? null) ? $item->stats : null),
            'reactions' => NewsEngagement::reactionMetrics(is_array($item->stats ?? null) ? $item->stats : null),
            'order' => (int) ($item->order ?? 0),
            'gazette_issue_id' => isset($item->gazette_issue_id) ? (int) $item->gazette_issue_id : null,
            'gazette_slot_kind' => $gazetteSlotKind,
            'gazette_placement_label' => $gazettePlacementLabel,
            'publication' => NewsPublication::columnExists()
                ? NewsPublication::normalize((string) ($item->publication ?? NewsPublication::LAGIMDAN))
                : NewsPublication::LAGIMDAN,
            'gnome_edition_number' => NewsPublication::isGnome($item) && is_array($item->stats ?? null)
                ? (int) ($item->stats['gnome_edition_number'] ?? 0)
                : null,
            'gnome_slot_kind' => $this->gnomeSlotKindFromItem($item),
        ];
    }

    public function featured(int $limit = 5): array
    {
        $locale = app()->getLocale();

        return Cache::remember($this->cacheKey("featured.{$locale}.{$limit}"), $this->cacheTtl(), function () use ($limit) {
            return $this->publishedSource()
                ->filter(fn ($item) => $this->isSliderMasthead($item))
                ->take($limit)
                ->map(fn ($item) => $this->transformItem($item))
                ->values()
                ->all();
        });
    }

    public function isSliderMasthead(mixed $item): bool
    {
        if ((bool) ($item->is_breaking ?? false)) {
            return true;
        }

        $stats = is_array($item->stats ?? null) ? $item->stats : [];
        $submission = is_array($stats['submission'] ?? null) ? $stats['submission'] : [];
        if (($submission['gazette_slot_kind'] ?? null) === 'lead') {
            return true;
        }

        if (in_array(($stats['gazette_placement'] ?? null), ['cover_lead', 'masthead_slider'], true)) {
            return true;
        }

        return false;
    }

    public function paginate(int $page = 1, int $perPage = 9, ?string $newsType = null, ?string $search = null): array
    {
        $locale = app()->getLocale();
        $searchKey = $search ? md5(mb_strtolower(trim($search))) : 'all';
        $typeKey = $newsType ?: 'all';
        $cacheKey = $this->cacheKey("list.{$locale}.p{$page}.s{$perPage}.t{$typeKey}.q{$searchKey}");

        return Cache::remember($cacheKey, $this->cacheTtl(), function () use ($page, $perPage, $newsType, $search) {
            $listQuery = $this->publishedQuery();
            $this->applyPublicSearch($listQuery, $search);
            if ($newsType) {
                $this->applyNewsTypeFilter($listQuery, $newsType);
            }

            $filtered = (clone $listQuery)
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->get()
                ->filter(fn (News $item) => ! $this->isSliderMasthead($item))
                ->values();

            $total = $filtered->count();
            $lastPage = max(1, (int) ceil($total / $perPage));
            $page = min(max(1, $page), $lastPage);
            $slice = $filtered->slice(($page - 1) * $perPage, $perPage)->values();

            $searchTerm = trim((string) $search);
            if ($searchTerm !== '') {
                $countsQuery = $this->publishedQuery();
                $this->applyPublicSearch($countsQuery, $search);
                $typeCounts = $this->typeCounts($countsQuery->get());
            } else {
                $typeCounts = $this->globalPublishedTypeCounts();
            }

            return [
                'data' => $slice->map(fn ($item) => $this->transformItem($item))->values()->all(),
                'meta' => [
                    'current_page' => $page,
                    'last_page' => $lastPage,
                    'per_page' => $perPage,
                    'total' => $total,
                ],
                'type_counts' => $typeCounts,
            ];
        });
    }

    /**
     * Akış okuma: manşet dahil tüm yayınlar, yeniden eskiye.
     *
     * @return array{data: array<int, array<string, mixed>>, meta: array<string, int>, type_counts: array<string, int>}
     */
    public function paginateStream(int $page = 1, int $perPage = 12, ?string $search = null, ?string $newsType = null): array
    {
        $locale = app()->getLocale();
        $searchKey = $search ? md5(mb_strtolower(trim($search))) : 'all';
        $typeKey = $newsType ?: 'all';
        $cacheKey = $this->cacheKey("stream.{$locale}.p{$page}.s{$perPage}.t{$typeKey}.q{$searchKey}");

        return Cache::remember($cacheKey, $this->cacheTtl(), function () use ($page, $perPage, $search, $newsType) {
            $listQuery = $this->publishedQuery();
            if ($newsType) {
                $this->applyNewsTypeFilter($listQuery, $newsType);
            }
            $this->applyPublicSearch($listQuery, $search);

            $filtered = (clone $listQuery)
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->get()
                ->values();

            $total = $filtered->count();
            $lastPage = max(1, (int) ceil($total / $perPage));
            $page = min(max(1, $page), $lastPage);
            $slice = $filtered->slice(($page - 1) * $perPage, $perPage)->values();

            $searchTerm = trim((string) $search);
            if ($searchTerm !== '') {
                $countsQuery = $this->publishedQuery();
                $this->applyPublicSearch($countsQuery, $search);
                $typeCounts = $this->typeCounts($countsQuery->get());
            } else {
                $typeCounts = $this->globalPublishedTypeCounts();
            }

            return [
                'data' => $slice->map(fn ($item) => $this->transformItem($item))->values()->all(),
                'meta' => [
                    'current_page' => $page,
                    'last_page' => $lastPage,
                    'per_page' => $perPage,
                    'total' => $total,
                ],
                'type_counts' => $typeCounts,
            ];
        });
    }

    protected function publishedQuery(): Builder
    {
        $query = News::query()
            ->where('status', 'published')
            ->where('is_active', true);

        $query = $this->scopeLagimdanSesler($query);

        if (Schema::hasTable('gazette_issues') && Schema::hasColumn('news', 'gazette_issue_id')) {
            $hiddenIssueIds = app(GazetteIssueService::class)->weeklyIssueIdsHiddenUntilActive();
            if ($hiddenIssueIds !== []) {
                $query->where(function (Builder $q) use ($hiddenIssueIds) {
                    $q->whereNull('gazette_issue_id')
                        ->orWhereNotIn('gazette_issue_id', $hiddenIssueIds);
                });
            }
        }

        return $query;
    }

    protected function scopeLagimdanSesler(Builder $query): Builder
    {
        if (! NewsPublication::columnExists()) {
            return $query;
        }

        return $query->where('publication', NewsPublication::LAGIMDAN);
    }

    /**
     * @return array{current: array<string, mixed>|null, archive: array<int, array<string, mixed>>, brand: array<string, mixed>}
     */
    public function gnomeCrySheet(?int $editionId = null, ?int $editionNumber = null): array
    {
        if (! NewsPublication::columnExists()) {
            return [
                'current' => null,
                'archive' => [],
                'brand' => config('gazette.publications.gnome_ciglisi', []),
            ];
        }

        $locale = app()->getLocale();
        $cacheSuffix = $editionId
            ? "gnome.{$editionId}"
            : ($editionNumber ? "gnome.n{$editionNumber}" : 'gnome.current');

        return Cache::remember($this->cacheKey("{$cacheSuffix}.{$locale}"), $this->cacheTtl(), function () use ($editionId, $editionNumber) {
            $rows = News::query()
                ->where('publication', NewsPublication::GNOME_CIGLISI)
                ->where('status', 'published')
                ->orderBy('id')
                ->get();

            $editions = $this->composeGnomeEditions($rows);

            $total = count($editions);
            $current = null;
            $currentIndex = -1;

            if ($editionId) {
                $currentIndex = (int) collect($editions)->search(
                    fn (array $row) => $this->gnomeEditionMatchesNewsId($row, $editionId)
                );
            } elseif ($editionNumber) {
                $currentIndex = (int) collect($editions)->search(
                    fn (array $row) => (int) ($row['gnome_edition_number'] ?? 0) === $editionNumber
                );
            } elseif ($total > 0) {
                $currentIndex = $total - 1;
            }

            if ($currentIndex >= 0 && isset($editions[$currentIndex])) {
                $current = $editions[$currentIndex];
            }

            $prev = $currentIndex > 0 ? $editions[$currentIndex - 1] : null;
            $next = $currentIndex >= 0 && $currentIndex < $total - 1 ? $editions[$currentIndex + 1] : null;

            return [
                'current' => $current,
                'editions' => $editions,
                'archive' => array_reverse($editions),
                'total_editions' => $total,
                'current_edition_number' => $current ? (int) ($current['gnome_edition_number'] ?? 0) : 0,
                'navigation' => [
                    'index' => $currentIndex,
                    'prev_id' => $prev ? $this->gnomeEditionNavId($prev) : null,
                    'next_id' => $next ? $this->gnomeEditionNavId($next) : null,
                    'prev_number' => $prev['gnome_edition_number'] ?? null,
                    'next_number' => $next['gnome_edition_number'] ?? null,
                ],
                'brand' => config('gazette.publications.gnome_ciglisi', []),
            ];
        });
    }

    protected function likeOperator(): string
    {
        return DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
    }

    protected function escapeLike(string $value): string
    {
        return addcslashes($value, '%_\\');
    }

    protected function applyPublicSearch(Builder $query, ?string $search): void
    {
        $term = trim((string) $search);
        if ($term === '') {
            return;
        }

        $op = $this->likeOperator();
        $needle = '%'.$this->escapeLike($term).'%';
        $textColumns = [
            'title',
            'description',
            'full_story',
            'testimony',
            'location_badge',
            'author',
            'author_role',
            'category',
            'tag',
        ];

        $query->where(function (Builder $q) use ($op, $needle, $textColumns) {
            foreach ($textColumns as $column) {
                $q->orWhere($column, $op, $needle);
            }

            $driver = DB::connection()->getDriverName();
            if ($driver === 'pgsql') {
                $q->orWhereRaw('stats::text '.$op.' ?', [$needle]);
            } else {
                $q->orWhere('stats', $op, $needle);
            }
        });
    }

    /**
     * @param  Collection<int, News|object>  $items
     */
    public function typeCountsForCollection(Collection $items): array
    {
        return $this->typeCounts($items);
    }

    /**
     * Tür filtresi rozetleri: tüm sayılardaki yayındaki haberler (sayı seçiminden bağımsız).
     *
     * @return array<string, int>
     */
    public function globalPublishedTypeCounts(): array
    {
        return Cache::remember($this->cacheKey('type_counts.global'), $this->cacheTtl(), function () {
            $counts = [];
            foreach (array_keys(config('news.types', [])) as $key) {
                $counts[$key] = 0;
            }

            $rows = $this->publishedQuery()
                ->reorder()
                ->select('news_type', 'category')
                ->selectRaw('COUNT(*) as aggregate')
                ->groupBy('news_type', 'category')
                ->get();

            foreach ($rows as $row) {
                $resolved = NewsTypeResolver::normalize(
                    is_string($row->news_type) ? $row->news_type : null,
                    is_string($row->category) ? $row->category : null,
                );
                if (isset($counts[$resolved])) {
                    $counts[$resolved] += (int) $row->aggregate;
                }
            }

            return $counts;
        });
    }

  /**
     * @return Collection<int, News|object>
     */
    public function publishedForIssue(int $issueId, ?string $newsType = null, ?string $search = null): Collection
    {
        $query = $this->publishedQuery()
            ->where('gazette_issue_id', $issueId);
        $this->applyPublicSearch($query, $search);
        if ($newsType) {
            $this->applyNewsTypeFilter($query, $newsType);
        }

        return $this->sortForGazetteIssue($query->orderByDesc('created_at')->orderByDesc('id')->get());
    }

    protected function applyNewsTypeFilter(Builder $query, string $newsType): void
    {
        $typeKeys = NewsTypeResolver::keysForFilter($newsType);
        $categoryValues = NewsTypeResolver::categoryValuesForFilter($newsType);

        $query->where(function (Builder $filter) use ($typeKeys, $categoryValues) {
            $filter->whereIn('news_type', $typeKeys);

            if ($categoryValues !== []) {
                $filter->orWhere(function (Builder $fallback) use ($categoryValues) {
                    $fallback->where(function (Builder $type) {
                        $type->whereNull('news_type')
                            ->orWhereNotIn('news_type', NewsTypeResolver::knownKeys());
                    })->whereIn('category', $categoryValues);
                });
            }
        });
    }

    protected function typeCounts(Collection $items): array
    {
        $counts = [];
        foreach (config('news.types', []) as $key => $config) {
            $counts[$key] = 0;
        }

        foreach ($items as $item) {
            $type = NewsTypeResolver::normalize($item->news_type ?? null, (string) ($item->category ?? ''));
            if (isset($counts[$type])) {
                $counts[$type]++;
            }
        }

        return $counts;
    }

    public function isGazetteCornerArticle(News $news): bool
    {
        $stats = is_array($news->stats) ? $news->stats : [];
        $submission = is_array($stats['submission'] ?? null) ? $stats['submission'] : [];

        if (($submission['gazette_slot_kind'] ?? null) === 'corner') {
            return true;
        }

        if (($stats['gazette_placement'] ?? null) === 'cover_corner') {
            return true;
        }

        $tag = (string) ($news->tag ?? '');

        return str_contains($tag, 'Köşe Yazısı');
    }

    /** Published article readable via public show (feed may hide inactive corner pieces). */
    public function findPublishedForShow(int $id): ?News
    {
        $model = News::query()
            ->where('id', $id)
            ->where('status', 'published')
            ->first();

        if (! $model) {
            return null;
        }

        return $this->publishedShowCandidate($model);
    }

    public function findPublishedForShowBySlug(string $slug): ?News
    {
        if (! \App\ValiantShade\Support\NewsSlug::isValidFormat($slug)) {
            return null;
        }

        $model = News::query()
            ->where('slug', $slug)
            ->where('status', 'published')
            ->first();

        if (! $model) {
            return null;
        }

        return $this->publishedShowCandidate($model);
    }

    protected function publishedShowCandidate(News $model): ?News
    {
        $issueId = (int) ($model->gazette_issue_id ?? 0);
        if ($issueId > 0 && Schema::hasTable('gazette_issues')) {
            $issue = \App\Models\GazetteIssue::query()->find($issueId);
            if ($issue && ! app(GazetteIssueService::class)->weeklyIssueShowsPublicArticles($issue)) {
                return null;
            }
        }

        return $model;
    }

    public function findPublished(int $id): ?array
    {
        $locale = app()->getLocale();

        return Cache::remember($this->cacheKey("show.{$locale}.{$id}"), $this->cacheTtl(), function () use ($id) {
            $item = $this->findPublishedForShow($id);

            return $item ? $this->transformItem($item) : null;
        });
    }

    public function findPublishedBySlug(string $slug): ?array
    {
        $locale = app()->getLocale();
        $slug = trim($slug);

        return Cache::remember($this->cacheKey("show.slug.{$locale}.{$slug}"), $this->cacheTtl(), function () use ($slug) {
            $item = $this->findPublishedForShowBySlug($slug);

            return $item ? $this->transformItem($item) : null;
        });
    }

    public function bootstrap(int $page = 1, int $perPage = 9, ?string $newsType = null, ?string $search = null): array
    {
        return [
            'featured' => $this->featured(),
            'types' => collect(config('news.types', []))->map(fn ($cfg, $key) => [
                'key' => $key,
                'label' => $cfg['label'],
                'badge_color' => $cfg['badge_color'],
            ])->values()->all(),
            'feed' => $this->paginate($page, $perPage, $newsType, $search),
        ];
    }

    protected function hasCustomGazetteImage(mixed $item): bool
    {
        $path = $this->normalizedImagePath($item->image_url ?? null);
        if ($path === null || $path === '') {
            return false;
        }

        $generic = [
            'static/valiant-shade/assets/img/gazete/title/whispers.jpg',
            'static/valiant-shade/assets/img/gazete/title/dragon_quest.jpg',
        ];

        foreach ($generic as $stock) {
            $stock = ltrim(str_replace('\\', '/', $stock), '/');
            if ($path === $stock || basename($path) === basename($stock)) {
                return false;
            }
        }

        return true;
    }

    protected function sanitizePublicLocationBadge(?string $badge): ?string
    {
        if ($badge === null || trim($badge) === '') {
            return null;
        }

        if (preg_match('/\b(ai|yapay\s*zeka|generated|üretim|chatgpt|gemini|midjourney)\b/ui', $badge)) {
            return null;
        }

        return GazetteTypography::scrub($badge);
    }

    protected function sanitizePublicAuthorRole(mixed $item): ?string
    {
        $role = GazetteTypography::scrub($item->author_role ?? null);
        if ($role === null || trim($role) === '') {
            return null;
        }

        if (preg_match('/onay[ıi]\s*bekliyor|editör onayı/ui', $role)) {
            return null;
        }

        $stats = is_array($item->stats ?? null) ? $item->stats : [];
        $submission = is_array($stats['submission'] ?? null) ? $stats['submission'] : [];
        $slotKind = (string) ($submission['gazette_slot_kind'] ?? '');
        if ($slotKind === 'flash' || (bool) ($item->is_breaking ?? false)) {
            return null;
        }

        return $role;
    }

    protected function normalizedImagePath(?string $url): ?string
    {
        if ($url === null || trim($url) === '') {
            return null;
        }

        $url = str_replace('\\', '/', trim($url));

        if (str_starts_with($url, 'http://') || str_starts_with($url, 'https://') || str_starts_with($url, '//')) {
            $parsed = parse_url($url, PHP_URL_PATH);

            return $parsed ? ltrim($parsed, '/') : null;
        }

        return ltrim($url, '/');
    }

    protected function gnomeSlotKindFromItem(mixed $item): string
    {
        if (! NewsPublication::isGnome($item)) {
            return 'main';
        }
        $stats = is_array($item->stats ?? null) ? $item->stats : [];
        $submission = is_array($stats['submission'] ?? null) ? $stats['submission'] : [];
        $kind = strtolower(trim((string) ($submission['gnome_slot_kind'] ?? 'main')));

        return $kind === 'corner' ? 'corner' : 'main';
    }

    /**
     * @param  Collection<int, News>  $rows
     * @return array<int, array<string, mixed>>
     */
    protected function composeGnomeEditions(Collection $rows): array
    {
        /** @var array<int, array{main: ?News, corner: ?News}> $groups */
        $groups = [];

        foreach ($rows->values() as $index => $row) {
            $stats = is_array($row->stats) ? $row->stats : [];
            $num = (int) ($stats['gnome_edition_number'] ?? 0);
            if ($num <= 0) {
                $num = $index + 1;
            }

            $slot = $this->gnomeSlotKindFromItem($row);
            $slotKey = $slot === 'corner' ? 'corner' : 'main';

            if (! isset($groups[$num])) {
                $groups[$num] = ['main' => null, 'corner' => null];
            }

            if ($groups[$num][$slotKey] === null) {
                $groups[$num][$slotKey] = $row;
            }
        }

        ksort($groups);

        $editions = [];
        foreach ($groups as $num => $pair) {
            $editions[] = $this->composeGnomeEditionPayload((int) $num, $pair['main'], $pair['corner']);
        }

        return $editions;
    }

    /**
     * @return array<string, mixed>
     */
    protected function composeGnomeEditionPayload(int $number, ?News $main, ?News $corner): array
    {
        $mainPayload = $main ? $this->transformItem($main) : null;
        $cornerPayload = $corner ? $this->transformItem($corner) : null;
        $display = $mainPayload ?? $cornerPayload ?? [];

        return array_merge($display, [
            'gnome_edition_number' => $number,
            'gnome_sheet_main' => $mainPayload,
            'gnome_sheet_corner' => $cornerPayload,
        ]);
    }

    /**
     * @param  array<string, mixed>  $edition
     */
    protected function gnomeEditionMatchesNewsId(array $edition, int $newsId): bool
    {
        if ($newsId <= 0) {
            return false;
        }

        if ((int) ($edition['id'] ?? 0) === $newsId) {
            return true;
        }

        return (int) ($edition['gnome_sheet_main']['id'] ?? 0) === $newsId
            || (int) ($edition['gnome_sheet_corner']['id'] ?? 0) === $newsId;
    }

    /**
     * @param  array<string, mixed>  $edition
     */
    protected function gnomeEditionNavId(array $edition): ?int
    {
        $mainId = (int) ($edition['gnome_sheet_main']['id'] ?? 0);
        if ($mainId > 0) {
            return $mainId;
        }

        $cornerId = (int) ($edition['gnome_sheet_corner']['id'] ?? 0);

        return $cornerId > 0 ? $cornerId : (int) ($edition['id'] ?? 0);
    }
}
