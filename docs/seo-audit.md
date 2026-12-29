# SEO audit

Checked on 2026-12-29 against the live site `https://doren-ks.shop` (all 33 sitemap addresses) and the code. Rankings, traffic and conversions are **not** measured here: no Search Console or Analytics access is connected.

## Business facts used

| Topic | Value | Source |
| --- | --- | --- |
| Business | Men's clothing shop | Catalog |
| Location | Prizren, Kosovo | Site text, not independently confirmed |
| Delivery | Kosovo, Albania, North Macedonia | Site text, not independently confirmed |
| Catalog | 27 active products in 5 collections; `Bluza` and `Pantallona` are empty | Live database |
| Language | Product and collection text is Albanian; menus, titles and `lang` are English | Live pages |
| Main goal | Completed checkout | Site flow |
| Street address, opening hours, phone | Unknown | Not on the site |

## Findings

| Priority | Finding | Status |
| --- | --- | --- |
| High | Pages had no heading, text or links in their HTML until JavaScript ran | Fixed on this branch |
| High | Scheduled audits and queued jobs never run: the server has no cron entry or queue worker, and no audit has ever completed | Code ready; the cron entry needs approval |
| High | The site opens on `http://`, `https://www.` and `/index.php/...` without redirecting to `https://doren-ks.shop` | Needs approval (redirects) |
| High | English page language and titles around Albanian content, such as "Men's Jakne in Kosovo" | Needs a decision on the main language |
| Medium | 14 content issues: 13 products repeat another product's description and two products are both named "Maica Polo" | Needs content from the owner |
| Medium | Product data contained an empty `sku`; descriptions contained line breaks and were one character over the limit | Fixed on this branch |
| Medium | Sitemap had no dates of change | Fixed on this branch |
| Medium | The audit only read the database and never opened a page | Fixed on this branch |
| Medium | Product photos and files slow down pages | Done on `feature/faster-pages`, not merged |
| Medium | Google Analytics loads for everyone without asking for consent, and no shop events (cart, checkout, purchase) are sent | Needs approval |
| Low | `/build.zip`, an old copy of the built site files, can be downloaded by anyone | Needs approval (deletion) |

Unknown pages and products return 404, search results and private pages are `noindex`, and `robots.txt` and the sitemap work.

## Roadmap

1. Release this branch and `feature/faster-pages`.
2. Add the cron entry, then set `SEO_AUDIT_ENABLED=true`.
3. Redirect every variant to `https://doren-ks.shop`.
4. Choose the main language and align titles, menus and `lang`.
5. Write a distinct description for each product.
6. Connect Search Console and submit the sitemap, then choose keywords from real searches.
7. Add consent and shop events to Analytics.
