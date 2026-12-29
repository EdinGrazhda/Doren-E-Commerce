# SEO system

## What does what

| Part | Purpose |
| --- | --- |
| `App\Services\SeoMetadata` | Titles, descriptions, canonical links, robots rules, social tags and structured data |
| `resources/views/prerender/` | Plain HTML version of the home, collection and product pages, placed in the React container |
| `SitemapController` | `/sitemap.xml`, split into parts for large catalogs, with the last change of each product |
| `App\Services\AuditSeoCatalog` | Checks products, collections and settings |
| `App\Services\AuditSeoPages` | Opens robots.txt, the sitemap, the home page, 5 collections and the 5 products changed last |
| `RunSeoAudit`, `seo:audit` | Runs an audit in the queue, on a schedule or directly |
| `App\Services\StorefrontActivity` | Counts visitors, page views, sources and search robots |
| `/dashboard/seo` | Website activity and check results. Needs `seo.read`; starting an audit needs `seo.run` |

## Prerendered pages

React replaces the plain version when it loads. Everyone receives the same HTML, so keep the plain version limited to facts that the React page also shows. When a storefront page changes its heading, text or links, change its Blade view too. If Inertia SSR runs, its output is used instead.

## Page audit

It only requests the address in `SEO_CANONICAL_URL`, never follows redirects, and refuses IP addresses, local names and addresses with credentials. It reports pages that do not open, are hidden from search, have a wrong canonical link or have no heading, and a robots.txt that blocks the site.

## Website activity

The shop reports each public page a visitor opens to `/visits`. Signed-in staff and robots are left out. No cookie, IP address or browser name is stored: each visitor gets a code that changes every day, so someone who returns on another day counts again. Records older than `seo.activity.keep_days` (365) are removed.

Search and AI robots are counted when they open a public page. They are recognized by the name they send, which can be faked.

"Run SEO check" works without a queue worker. It starts right after the button's response is sent.

## Automation

Add one cron entry on the server. It runs the daily audit at 03:00 and empties the job queue every minute:

```
* * * * * cd /home/doregcok && /usr/local/bin/php artisan schedule:run >/dev/null 2>&1
```

Run one audit now with `php artisan seo:audit --sync`.

Audits only report. Nothing changes content, addresses, redirects or indexing automatically.

## Settings

| Variable | Default | Meaning |
| --- | --- | --- |
| `SEO_CANONICAL_URL` | `APP_URL` | Public address |
| `SEO_INDEXING_ENABLED` | `true` | `false` hides the whole site from search |
| `SEO_LOCALE` | `APP_LOCALE` | Language named in structured data |
| `SEO_SITE_NAME` | `Doren Menswear` | Name in search and shares |
| `SEO_AUDIT_ENABLED` | `false` | Daily audit |
| `SEO_AUDIT_PRODUCT_LIMIT` | `1000` | Products per audit |
| `SEO_AUDIT_HISTORY_LIMIT` | `20` | Audits shown in the panel |
| `SEO_SITEMAP_PAGE_SIZE` | `10000` | Addresses per sitemap file |

## Not connected

Search Console, keyword volumes, rankings, AI citations and AI text generation. They need accounts or keys, and no numbers are invented in their place. There are no translated pages, so there are no `hreflang` links.
