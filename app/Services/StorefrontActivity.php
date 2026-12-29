<?php

namespace App\Services;

use App\Models\CrawlerVisit;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\StorefrontVisit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Lottery;
use Illuminate\Support\Str;

/**
 * Counts visits to the public shop without cookies, IP addresses or accounts.
 */
class StorefrontActivity
{
    private const int OnlineMinutes = 5;

    private const int ListLimit = 10;

    /** Part of the browser name sent by the robot => name shown to the admin. */
    private const array Crawlers = [
        'Googlebot' => 'Google',
        'Google-InspectionTool' => 'Google',
        'bingbot' => 'Bing',
        'DuckDuckBot' => 'DuckDuckGo',
        'YandexBot' => 'Yandex',
        'Applebot' => 'Apple',
        'OAI-SearchBot' => 'ChatGPT',
        'ChatGPT-User' => 'ChatGPT',
        'GPTBot' => 'ChatGPT',
        'Claude' => 'Claude',
        'Perplexity' => 'Perplexity',
        'facebookexternalhit' => 'Facebook',
        'meta-external' => 'Facebook',
    ];

    /** Site name in the referring address => name shown to the admin. */
    private const array Sources = [
        'google' => 'Google',
        'bing' => 'Bing',
        'duckduckgo' => 'DuckDuckGo',
        'yahoo' => 'Yahoo',
        'instagram' => 'Instagram',
        'facebook' => 'Facebook',
        'tiktok' => 'TikTok',
        'chatgpt' => 'ChatGPT',
        'perplexity' => 'Perplexity',
        'claude' => 'Claude',
    ];

    public function recordVisit(string $path, bool $isEntry, ?string $referrer, string $ip, string $userAgent, string $ownHost): void
    {
        if ($this->isAutomated($userAgent) || ! $this->isCountedPath($path)) {
            return;
        }

        $today = $this->today()->toDateString();

        StorefrontVisit::query()->upsert(
            [[
                'visited_on' => $today,
                'visitor_hash' => hash_hmac('sha256', "{$today}|{$ip}|{$userAgent}", (string) config('app.key')),
                'path' => $path,
                'source' => $isEntry ? $this->sourceName($referrer, $ownHost) : null,
                'views' => 1,
                'last_seen_at' => now(),
            ]],
            ['visited_on', 'visitor_hash', 'path'],
            ['views' => DB::raw('storefront_visits.views + 1'), 'last_seen_at'],
        );

        Lottery::odds(1, 500)->winner(fn () => $this->prune())->choose();
    }

    public function recordCrawler(string $path, string $crawler): void
    {
        CrawlerVisit::query()->upsert(
            [['visited_on' => $this->today()->toDateString(), 'crawler' => $crawler, 'path' => $path, 'hits' => 1, 'last_seen_at' => now()]],
            ['visited_on', 'crawler', 'path'],
            ['hits' => DB::raw('crawler_visits.hits + 1'), 'last_seen_at'],
        );
    }

    public function crawlerName(string $userAgent): ?string
    {
        foreach (self::Crawlers as $needle => $name) {
            if (stripos($userAgent, $needle) !== false) {
                return $name;
            }
        }

        return null;
    }

    public function prune(): void
    {
        $oldest = $this->today()->subDays((int) config('seo.activity.keep_days'))->toDateString();

        StorefrontVisit::query()->where('visited_on', '<', $oldest)->delete();
        CrawlerVisit::query()->where('visited_on', '<', $oldest)->delete();
    }

    /** @return array<string, mixed> */
    public function report(int $days): array
    {
        $today = $this->today();
        $from = $today->subDays($days - 1);
        $since = $from->toDateString();
        $visits = fn () => StorefrontVisit::query()->where('visited_on', '>=', $since);
        // The visitor code changes every day, so these are visitors per day added up.
        $visitors = 'count(distinct visitor_hash) as visitors';

        $byDay = $visits()->toBase()->selectRaw("visited_on, {$visitors}, sum(views) as views")->groupBy('visited_on')->get()
            ->keyBy(fn (object $row): string => substr((string) $row->visited_on, 0, 10));
        $daily = collect(range(0, $days - 1))->map(function (int $offset) use ($from, $byDay): array {
            $date = $from->addDays($offset)->toDateString();

            return ['date' => $date, 'visitors' => (int) ($byDay[$date]->visitors ?? 0), 'views' => (int) ($byDay[$date]->views ?? 0)];
        });
        $pages = $visits()->toBase()->selectRaw("path, {$visitors}, sum(views) as views")
            ->groupBy('path')->orderByDesc('visitors')->orderByDesc('views')->orderBy('path')->limit(self::ListLimit)->get();
        $recent = $visits()->whereNotNull('last_seen_at')->latest('last_seen_at')->latest('id')->limit(self::ListLimit)->get(['path', 'source', 'last_seen_at']);
        $names = $this->pageNames($pages->pluck('path')->merge($recent->pluck('path')));
        $visitorsOf = fn (string $pattern): int => (int) $visits()->where('path', 'like', $pattern)->distinct()->count('visitor_hash');

        return [
            'days' => $days,
            'counting_since' => ($first = StorefrontVisit::query()->min('visited_on')) === null ? null : substr((string) $first, 0, 10),
            'totals' => [
                'online' => (int) StorefrontVisit::query()->where('last_seen_at', '>=', now()->subMinutes(self::OnlineMinutes))->distinct()->count('visitor_hash'),
                'visitors' => $daily->sum('visitors'),
                'views' => $daily->sum('views'),
                'orders' => Order::query()->where('created_at', '>=', $from->utc())->count(),
            ],
            'daily' => $daily->all(),
            'steps' => ['product' => $visitorsOf('/products/%'), 'cart' => $visitorsOf('/cart'), 'checkout' => $visitorsOf('/checkout')],
            'pages' => $pages->map(fn (object $row): array => [
                'path' => $row->path, 'name' => $names[$row->path], 'visitors' => (int) $row->visitors, 'views' => (int) $row->views,
            ])->all(),
            'sources' => $visits()->toBase()->whereNotNull('source')->selectRaw("source as name, {$visitors}")
                ->groupBy('source')->orderByDesc('visitors')->orderBy('source')->limit(self::ListLimit)->get()
                ->map(fn (object $row): array => ['name' => $row->name, 'visitors' => (int) $row->visitors])->all(),
            'crawlers' => CrawlerVisit::query()->where('visited_on', '>=', $since)
                ->selectRaw('crawler, sum(hits) as hits, max(last_seen_at) as last_seen_at')
                ->groupBy('crawler')->orderByDesc('hits')->get()
                ->map(fn (CrawlerVisit $row): array => ['name' => $row->crawler, 'hits' => $row->hits, 'last_seen_at' => $row->last_seen_at?->toISOString()])->all(),
            'recent' => $recent->map(fn (StorefrontVisit $visit): array => [
                'path' => $visit->path, 'name' => $names[$visit->path], 'source' => $visit->source, 'last_seen_at' => $visit->last_seen_at?->toISOString(),
            ])->all(),
        ];
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::now((string) config('seo.activity.timezone'))->startOfDay();
    }

    private function isAutomated(string $userAgent): bool
    {
        return $userAgent === '' || $this->crawlerName($userAgent) !== null
            || preg_match('/bot|crawl|spider|slurp|headless|lighthouse|curl|python/i', $userAgent) === 1;
    }

    /** Only real public pages are stored, so nobody can fill the table with made-up addresses. */
    private function isCountedPath(string $path): bool
    {
        if (in_array($path, ['/', '/cart', '/checkout'], true)) {
            return true;
        }

        if (preg_match('#^/(products|collections)/([^/]{1,170})$#', $path, $match) !== 1) {
            return false;
        }

        return $match[1] === 'products'
            ? Product::query()->where('slug', $match[2])->where('is_active', true)->exists()
            : ProductCategory::query()->where('slug', $match[2])->where('is_visible', true)->exists();
    }

    /** Null means the visitor came from another page of the shop. */
    private function sourceName(?string $referrer, string $ownHost): ?string
    {
        $host = Str::lower((string) (parse_url((string) $referrer, PHP_URL_HOST) ?: ''));

        if ($host === '') {
            return 'Direct';
        }

        $host = Str::chopStart($host, 'www.');

        if ($host === Str::chopStart(Str::lower($ownHost), 'www.')) {
            return null;
        }

        foreach (self::Sources as $site => $name) {
            if (preg_match("/(^|\\.){$site}\\.(com|ai|co\\.[a-z]{2}|com\\.[a-z]{2}|[a-z]{2})$/", $host) === 1) {
                return $name;
            }
        }

        return Str::limit($host, 97);
    }

    /**
     * @param  Collection<int, string>  $paths
     * @return array<string, string>
     */
    private function pageNames(Collection $paths): array
    {
        $slugs = fn (string $prefix): Collection => $paths->filter(fn (string $path): bool => str_starts_with($path, $prefix))
            ->map(fn (string $path): string => Str::after($path, $prefix));
        $products = Product::query()->whereIn('slug', $slugs('/products/'))->pluck('name', 'slug');
        $categories = ProductCategory::query()->whereIn('slug', $slugs('/collections/'))->pluck('name', 'slug');

        return $paths->unique()->mapWithKeys(fn (string $path): array => [$path => match (true) {
            $path === '/' => 'Home',
            $path === '/cart' => 'Shopping bag',
            $path === '/checkout' => 'Checkout',
            str_starts_with($path, '/products/') => $products[Str::after($path, '/products/')] ?? $path,
            default => $categories[Str::after($path, '/collections/')] ?? $path,
        }])->all();
    }
}
