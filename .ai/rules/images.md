---
paths:
  - '{app/Http/Controllers/Api/Admin/{ProductController,StorefrontBannerController}.php,app/Actions/Images/**}'
---

# Images

## Optimize local image uploads as WebP
All new local product, variant gallery, and storefront banner uploads must go through StoreOptimizedImage. It encodes WebP at quality 82 and proportionally caps the longest edge at 2000px; do not store original JPEG/PNG uploads directly.

## Show small images through ImageThumbnail
Cards and table rows must use ImageThumbnail::url() with CardWidth or RowWidth, not the full-size photo. Uploads create thumbnails automatically; `php artisan images:thumbnails` fills in missing ones and runs on every deploy. Keep the original for product galleries, SEO and social sharing.
