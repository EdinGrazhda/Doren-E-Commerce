<?php

namespace App\Http\Middleware;

use App\Services\StorefrontActivity;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class CountCrawlerVisits
{
    public function __construct(private readonly StorefrontActivity $activity) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    /** Runs after the page was sent, and a failure here must never affect the shop. */
    public function terminate(Request $request, Response $response): void
    {
        $crawler = $this->activity->crawlerName((string) $request->userAgent());

        if ($crawler === null || $response->getStatusCode() !== 200 || ! $request->routeIs('home', 'collections.show', 'products.show', 'sitemap')) {
            return;
        }

        try {
            $this->activity->recordCrawler('/'.ltrim($request->path(), '/'), $crawler);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
