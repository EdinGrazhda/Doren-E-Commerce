<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Requests a few of the store's own public pages and checks what a crawler receives.
 */
class AuditSeoPages
{
    private const int PagesPerSection = 5;

    private const int ConcurrentRequests = 4;

    private const int TimeoutSeconds = 8;

    public function __construct(private readonly SeoMetadata $seoMetadata) {}

    /**
     * @return array<int, array{code: string, severity: string, title: string, recommendation: string, path: string|null}>
     */
    public function run(): array
    {
        if (! config('seo.indexing_enabled') || ! $this->hasPublicOrigin()) {
            return [];
        }

        $pagePaths = $this->pagePaths();
        $responses = $this->fetch(['/robots.txt', '/sitemap.xml', ...$pagePaths]);

        return [
            ...$this->checkRobots($responses['/robots.txt']),
            ...$this->checkSitemap($responses['/sitemap.xml']),
            ...collect($pagePaths)->flatMap(fn (string $path): array => $this->checkPage($path, $responses[$path]))->all(),
        ];
    }

    /** Only a named public host is requested, never an address inside the network. */
    private function hasPublicOrigin(): bool
    {
        $origin = parse_url((string) config('seo.canonical_url'));
        $host = $origin['host'] ?? '';

        return is_array($origin)
            && in_array($origin['scheme'] ?? '', ['http', 'https'], true)
            && ! isset($origin['user'])
            && ! isset($origin['pass'])
            && str_contains($host, '.')
            && filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) === false
            && preg_match('/\.(localhost|local|internal)$/i', $host) !== 1;
    }

    /** @return array<int, string> */
    private function pagePaths(): array
    {
        $collections = ProductCategory::query()
            ->where('is_visible', true)
            ->whereHas('products', fn ($query) => $query->where('is_active', true))
            ->orderBy('sort_order')
            ->limit(self::PagesPerSection)
            ->pluck('slug')
            ->map(fn (string $slug): string => route('collections.show', ['category' => $slug], false));
        $products = Product::query()
            ->where('is_active', true)
            ->latest('updated_at')
            ->limit(self::PagesPerSection)
            ->pluck('slug')
            ->map(fn (string $slug): string => route('products.show', ['product' => $slug], false));

        return ['/', ...$collections, ...$products];
    }

    /**
     * @param  array<int, string>  $paths
     * @return array<string, Response|null>
     */
    private function fetch(array $paths): array
    {
        $responses = [];

        foreach (array_chunk($paths, self::ConcurrentRequests) as $chunk) {
            $results = Http::pool(fn (Pool $pool): array => array_map(
                fn (string $path) => $pool->as($path)
                    ->withoutRedirecting()
                    ->timeout(self::TimeoutSeconds)
                    ->get($this->seoMetadata->absoluteUrl($path)),
                $chunk,
            ));

            foreach ($chunk as $path) {
                $result = $results[$path] ?? null;
                $responses[$path] = $result instanceof Throwable ? null : $result;
            }
        }

        return $responses;
    }

    /** @return array<int, array<string, string|null>> */
    private function checkRobots(?Response $response): array
    {
        if ($response?->status() !== 200) {
            return [$this->finding('robots_unavailable', 'warning', 'robots.txt cannot be opened', 'Restore the public robots.txt file.', '/robots.txt')];
        }

        return preg_match('/^\s*Disallow:\s*\/\s*$/mi', $response->body()) === 1
            ? [$this->finding('robots_blocks_site', 'error', 'robots.txt blocks the whole site', 'Remove "Disallow: /" so search engines can visit the store.', '/robots.txt')]
            : [];
    }

    /** @return array<int, array<string, string|null>> */
    private function checkSitemap(?Response $response): array
    {
        return $response?->status() === 200 && str_contains($response->body(), '<loc>')
            ? []
            : [$this->finding('sitemap_unavailable', 'error', 'The sitemap cannot be opened', 'Check the application log and restore the sitemap.', '/sitemap.xml')];
    }

    /** @return array<int, array<string, string|null>> */
    private function checkPage(string $path, ?Response $response): array
    {
        if ($response?->status() !== 200) {
            $status = $response?->status() ?? 'no response';

            return [$this->finding('page_unavailable', 'error', "Public page does not open ({$status})", 'Check the application log and restore this page.', $path)];
        }

        $html = $response->body();
        $findings = [];

        if (preg_match('/<meta name="robots" content="[^"]*noindex/i', $html) === 1) {
            $findings[] = $this->finding('page_noindex', 'error', 'Public page is hidden from search', 'Confirm that this page should be indexed and remove the noindex rule.', $path);
        } elseif (! str_contains($html, '<link rel="canonical" href="'.e($this->seoMetadata->absoluteUrl($path)).'">')) {
            $findings[] = $this->finding('page_canonical_mismatch', 'warning', 'Canonical address is missing or different', 'Check SEO_CANONICAL_URL and the canonical link of this page.', $path);
        }

        if (preg_match('/<h1[\s>]/i', $html) !== 1) {
            $findings[] = $this->finding('page_heading_missing', 'warning', 'Page text is missing without JavaScript', 'Restore the prerendered page content so every crawler can read it.', $path);
        }

        return $findings;
    }

    /** @return array{code: string, severity: string, title: string, recommendation: string, path: string|null} */
    private function finding(string $code, string $severity, string $title, string $recommendation, ?string $path): array
    {
        return compact('code', 'severity', 'title', 'recommendation', 'path');
    }
}
