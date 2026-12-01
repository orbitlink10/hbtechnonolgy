<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class HbCatalogueFetch extends Command
{
    protected $signature = 'hb:catalogue:fetch
        {--out= : Snapshot path (default: storage/app/imports/hb/catalogue.json)}
        {--max-pages= : Limit listing pages per category (for testing)}
        {--categories-only : Discover categories and brands without product listings}
        {--delay= : Milliseconds between source requests}';

    protected $description = 'Fetch the public HB Technology catalogue into a repeatable JSON snapshot without changing the database';

    private string $base;

    private int $delayMs;

    private int $perPage;

    private array $failures = [];

    public function handle(): int
    {
        $this->base = rtrim((string) config('hb.source_base'), '/');
        $this->delayMs = max(0, (int) ($this->option('delay') ?? config('hb.delay_ms', 250)));
        $this->perPage = (int) config('hb.per_page', 100);

        $this->info('Fetching public catalogue from '.$this->base);

        try {
            $home = $this->fetchHtml('/');
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $brandLinks = $this->discoverBrandLinks($home);
        $brands = $this->discoverBrands($brandLinks);
        $categories = $this->discoverCategories();

        if ($categories === []) {
            $this->error('No category pages could be discovered.');

            return self::FAILURE;
        }

        $categoryByKey = collect($categories)->keyBy('key')->all();
        $products = [];
        $categoryProducts = [];
        $categoryStats = [];

        if (! $this->option('categories-only')) {
            $this->line('Fetching the all-products listing...');
            $allProducts = $this->fetchProductListing('products', 'Page', 2);

            foreach ($allProducts['results'] as $record) {
                $product = $this->normaliseProduct($record, $brands);
                $products[$product['source_id']] = $product;
            }

            $this->line(sprintf('  %d products in the all-products listing.', count($products)));

            foreach ($categories as $category) {
                $this->line(sprintf('Fetching %s (%d source page)', $category['name'], $category['source_page_id']));
                $response = $this->fetchProductListing(
                    $category['source_page_slug'],
                    'ProductCategory',
                    $category['source_page_id'],
                    (int) ($this->option('max-pages') ?: 0)
                );

                $categoryProducts[$category['key']] = [];
                $created = 0;

                foreach ($response['results'] as $record) {
                    $product = $this->normaliseProduct($record, $brands);
                    $products[$product['source_id']] = $products[$product['source_id']] ?? $product;
                    $categoryProducts[$category['key']][] = $product['source_id'];
                    $created++;
                }

                $categoryProducts[$category['key']] = array_values(array_unique($categoryProducts[$category['key']]));
                $categoryStats[$category['key']] = [
                    'source_total' => $response['total'],
                    'fetched' => $created,
                    'unique' => count($categoryProducts[$category['key']]),
                ];

                if ($response['total'] !== $created) {
                    $this->warn(sprintf(
                        '  Source reports %d products but %d were fetched. Check pagination or removed products.',
                        $response['total'],
                        $created
                    ));
                }
            }

            $this->line('Fetching brand counts...');

            foreach ($brands as $index => $brand) {
                try {
                    $response = $this->fetchProductListing($brand['source_page_slug'], 'ProductBrand', $brand['source_page_id'], 1);
                    $brands[$index]['source_total'] = $response['total'];
                } catch (RuntimeException $exception) {
                    $brands[$index]['source_total'] = null;
                    $this->failures[] = 'Brand '.$brand['slug'].': '.$exception->getMessage();
                }
            }
        }

        $productCategories = [];

        foreach ($categoryProducts as $categoryKey => $sourceIds) {
            foreach ($sourceIds as $sourceId) {
                $productCategories[$sourceId][] = $categoryKey;
            }
        }

        foreach ($products as $sourceId => $product) {
            if (! isset($productCategories[$sourceId])) {
                $products[$sourceId]['warnings'][] = 'not_found_in_any_category_listing';
            }
        }

        $sourceProducts = array_values($products);
        usort($sourceProducts, fn (array $a, array $b) => $a['source_id'] <=> $b['source_id']);

        $snapshot = [
            'meta' => [
                'source' => $this->base,
                'fetched_at' => now()->toIso8601String(),
                'currency' => 'KES',
                'per_page' => $this->perPage,
                'categories' => count($categories),
                'brands' => count($brands),
                'products' => count($sourceProducts),
                'memberships' => array_sum(array_map('count', $categoryProducts)),
                'category_stats' => $categoryStats,
                'failures' => $this->failures,
                'warnings' => [
                    'Prices and availability are source observations captured at the fetch time.',
                    'The source does not publish SKUs or stock quantities; replacement SKUs are stable internal identifiers.',
                    'Images are linked to the source record they were published with and must be spot-checked before launch.',
                ],
            ],
            'categories' => $categories,
            'brands' => array_values($brands),
            'products' => $sourceProducts,
            'category_products' => $categoryProducts,
            'product_categories' => $productCategories,
        ];

        $path = $this->option('out') ?: storage_path('app/imports/hb/catalogue.json');
        File::ensureDirectoryExists(dirname($path));
        File::put($path, json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));

        $this->newLine();
        $this->info('Snapshot written to '.$path);
        $this->table(['Metric', 'Count'], [
            ['Categories', count($categories)],
            ['Brands', count($brands)],
            ['Products', count($sourceProducts)],
            ['Category memberships', array_sum(array_map('count', $categoryProducts))],
            ['Failures', count($this->failures)],
        ]);

        if ($this->failures !== []) {
            $this->warn('Some source requests failed. Review meta.failures in the snapshot before importing.');
        }

        return self::SUCCESS;
    }

    private function discoverCategories(): array
    {
        $categories = [];

        foreach (config('hb.categories', []) as $definition) {
            try {
                $response = $this->request($definition['source_path']);
                $attributes = $this->pageAttributes($response->body());

                if ($attributes === null) {
                    throw new RuntimeException('Could not find the product listing widget on the category page.');
                }

                $breadcrumbs = $this->breadcrumbNames($response->body());
                $sourceName = end($breadcrumbs) ?: $definition['name'];

                $categories[] = [
                    'key' => $definition['key'],
                    'name' => $definition['name'],
                    'source_name' => $sourceName,
                    'slug' => $definition['slug'],
                    'parent' => $definition['parent'],
                    'position' => $definition['position'],
                    'source_path' => $definition['source_path'],
                    'source_url' => $response->effectiveUri() ? (string) $response->effectiveUri() : $this->base.$definition['source_path'],
                    'source_page_id' => (int) $attributes['page_id'],
                    'source_page_slug' => $attributes['page_slug'],
                    'source_page_type' => $attributes['page_type'],
                    'source_image' => $definition['image'] ? $this->absoluteUrl($definition['image']) : null,
                    'redirects' => $definition['redirects'] ?? [],
                ];

                $this->line(sprintf('  Category %-42s id=%-5d %s', $definition['key'], $attributes['page_id'], $sourceName));
            } catch (RuntimeException $exception) {
                $this->failures[] = 'Category '.$definition['key'].': '.$exception->getMessage();
                $this->warn('  Category '.$definition['key'].' failed: '.$exception->getMessage());
            }

            $this->pause();
        }

        return $categories;
    }

    private function discoverBrands(array $brandLinks): array
    {
        $links = [];

        foreach (array_keys(config('hb.brands', [])) as $slug) {
            $links[$slug] = config('hb.brands')[$slug];
        }

        foreach ($brandLinks as $slug => $name) {
            $links[$slug] = $name;
        }

        $brands = [];

        foreach ($links as $slug => $name) {
            try {
                $response = $this->request('/brands/'.$slug);
                $attributes = $this->pageAttributes($response->body());

                if ($attributes === null) {
                    throw new RuntimeException('Brand page did not contain a product listing widget.');
                }

                $brands[] = [
                    'slug' => $slug,
                    'name' => $name,
                    'source_name' => $this->lastBreadcrumb($response->body()) ?: $name,
                    'source_url' => $response->effectiveUri() ? (string) $response->effectiveUri() : $this->base.'/brands/'.$slug,
                    'source_page_id' => (int) $attributes['page_id'],
                    'source_page_slug' => $attributes['page_slug'],
                    'logo_candidates' => [
                        $this->base.'/uploads/img/product-brands/'.$slug.'.png',
                        $this->base.'/uploads/img/product-brands/'.$slug.'.webp',
                        $this->base.'/uploads/img/product-brands/'.$slug.'.jpg',
                    ],
                ];

                $this->line(sprintf('  Brand %-16s id=%d', $slug, $attributes['page_id']));
            } catch (RuntimeException $exception) {
                $this->failures[] = 'Brand '.$slug.': '.$exception->getMessage();
                $this->warn('  Brand '.$slug.' failed: '.$exception->getMessage());
            }

            $this->pause();
        }

        return $brands;
    }

    private function discoverBrandLinks(string $home): array
    {
        $links = [];
        preg_match_all(
            '#href="https?://[^/]+/brands/([a-z0-9-]+)"[^>]*>\s*<img[^>]+alt="([^"]*)"#i',
            $home,
            $matches,
            PREG_SET_ORDER
        );

        foreach ($matches as $match) {
            $links[strtolower($match[1])] = trim(html_entity_decode($match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }

        return $links;
    }

    private function fetchProductListing(string $pageSlug, string $pageType, int $pageId, int $maxPages = 0): array
    {
        $results = [];
        $total = 0;
        $pages = 0;
        $page = 1;

        do {
            $payload = $this->fetchJson($this->base.'/app/forms.php', [
                'object' => 'ProductItem',
                'action' => 'listing',
                'pageSlug' => $pageSlug,
                'pageType' => $pageType,
                'pageID' => $pageId,
                'page_num' => $page,
                'order' => 'pages.dateCreated DESC',
                'items' => $this->perPage,
            ]);

            $batch = $payload['results'] ?? [];
            $total = (int) ($payload['total_results'] ?? $total);
            $pages = max(1, (int) ($payload['pages'] ?? ceil($total / $this->perPage)));

            foreach ($batch as $record) {
                $results[] = $record;
            }

            if ($maxPages > 0 && $page >= $maxPages) {
                break;
            }

            $page++;
            $this->pause();
        } while ($page <= $pages);

        return [
            'results' => $results,
            'total' => $total,
            'pages' => $pages,
            'fetched_pages' => min($pages, $page - 1),
        ];
    }

    private function normaliseProduct(array $record, array $brands): array
    {
        $sourceId = (int) ($record['pageID'] ?? $record['id'] ?? 0);
        $name = $this->cleanString((string) ($record['pageTitle'] ?? ''));
        $slug = trim((string) ($record['pageSlug'] ?? ''));

        $price = $this->decimal($record['price'] ?? null);
        $exclusive = $this->decimal($record['taxable_price'] ?? null);
        $imagePath = trim((string) ($record['pageImage'] ?? ''));
        $thumbnail = trim((string) ($record['medium_thumbnail'] ?? $record['small_thumbnail'] ?? ''));
        $imageUrl = $imagePath !== '' ? $this->absoluteUrl($imagePath) : $thumbnail;
        $brandSourceId = (int) ($record['brand'] ?? 0);
        $brand = collect($brands)->firstWhere('source_page_id', $brandSourceId);

        $gallery = [];

        foreach ((array) ($record['images'] ?? []) as $image) {
            if (is_array($image)) {
                $candidate = $image['image_path'] ?? $image['thumbnail_path'] ?? $image['url'] ?? null;
                if (is_string($candidate) && $candidate !== '') {
                    $gallery[] = $this->absoluteUrl($candidate);
                }
            } elseif (is_string($image) && $image !== '') {
                $gallery[] = $this->absoluteUrl($image);
            }
        }

        $warnings = [];

        if ($name === '') {
            $warnings[] = 'missing_title';
        }
        if ($slug === '') {
            $warnings[] = 'missing_slug';
        }
        if ($price === null || $price <= 0) {
            $warnings[] = 'missing_source_price';
        }
        if ($imageUrl === '') {
            $warnings[] = 'missing_image';
        }
        if ($brandSourceId === 0) {
            $warnings[] = 'missing_brand';
        } elseif (! $brand) {
            $warnings[] = 'unmapped_source_brand_'.$brandSourceId;
        }
        if ($slug !== '' && $this->imageModelMismatch($name, $imagePath)) {
            $warnings[] = 'image_filename_differs_from_model';
        }

        return [
            'source_id' => $sourceId,
            'source_url' => (string) ($record['url'] ?? $this->base.'/'.$slug),
            'slug' => $slug,
            'name' => $name,
            'headline' => $this->cleanString((string) ($record['headline'] ?? '')),
            'meta_description' => $this->cleanString((string) ($record['pageDesc'] ?? '')),
            'description_html' => $this->cleanString((string) ($record['pageCont'] ?? '')),
            'overview_html' => $this->cleanString((string) ($record['overview'] ?? '')),
            'excerpt' => $this->cleanString((string) ($record['description'] ?? '')),
            'brand_source_id' => $brandSourceId,
            'brand' => $brand['slug'] ?? null,
            'brand_name' => $brand['name'] ?? null,
            'price_inclusive_minor' => $price === null ? null : (int) round($price * 100),
            'price_exclusive_minor' => $exclusive === null ? null : (int) round($exclusive * 100),
            'vat_amount_minor' => $this->decimal($record['vat_amount'] ?? null) === null ? null : (int) round($this->decimal($record['vat_amount']) * 100),
            'currency' => (string) ($record['currencyCode'] ?? 'KES'),
            'vat_applies' => (int) ($record['vat'] ?? 0) === 1,
            'availability' => (int) ($record['availability'] ?? 0) === 1,
            'featured' => (int) ($record['featured'] ?? 0) === 1,
            'active' => (int) ($record['active'] ?? 0) === 1,
            'source_created_at' => $record['dateCreated'] ?? null,
            'image_path' => $imagePath !== '' ? $imagePath : null,
            'image_url' => $imageUrl !== '' ? $imageUrl : null,
            'thumbnail_url' => $thumbnail !== '' ? $this->absoluteUrl($thumbnail) : null,
            'gallery' => array_values(array_unique($gallery)),
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    private function imageModelMismatch(string $title, string $imagePath): bool
    {
        if ($imagePath === '') {
            return false;
        }

        $image = strtolower(pathinfo($imagePath, PATHINFO_FILENAME));
        $normalisedTitle = strtolower(preg_replace('/[^a-z0-9]+/i', ' ', $title) ?? $title);
        $normalisedImage = strtolower(preg_replace('/[^a-z0-9]+/i', ' ', $image) ?? $image);

        if (preg_match('/\(([a-z0-9-]{3,24})\)\s*$/i', $title, $match)) {
            $code = strtolower($match[1]);
            if (str_contains($normalisedImage, $code) || str_contains($image, $code)) {
                return false;
            }
        }

        $titleTokens = array_values(array_filter(explode(' ', $normalisedTitle), fn ($token) => strlen($token) > 2));
        $imageTokens = array_values(array_filter(explode(' ', $normalisedImage), fn ($token) => strlen($token) > 2));

        return count(array_intersect($titleTokens, $imageTokens)) < 2;
    }

    private function pageAttributes(string $html): ?array
    {
        $pattern = '#data-pageSlug="([^"]+)"[^>]*data-object="[^"]*"[^>]*data-items="[^"]*"[^>]*data-page-num="[^"]*"[^>]*data-pageType="([^"]+)"[^>]*data-pageID="(\d+)"#s';

        if (! preg_match($pattern, $html, $match)) {
            return null;
        }

        return [
            'page_slug' => $match[1],
            'page_type' => $match[2],
            'page_id' => (int) $match[3],
        ];
    }

    private function breadcrumbNames(string $html): array
    {
        if (! preg_match('#<ol class="breadcrumb">(.*?)</ol>#s', $html, $match)) {
            return [];
        }

        preg_match_all('#<li[^>]*>(.*?)</li>#s', $match[1], $items);

        return array_values(array_filter(array_map(
            fn ($item) => trim(preg_replace('/\s+/', ' ', strip_tags($item))),
            $items[1] ?? []
        )));
    }

    private function lastBreadcrumb(string $html): ?string
    {
        $crumbs = $this->breadcrumbNames($html);

        return $crumbs === [] ? null : end($crumbs);
    }

    private function request(string $path): Response
    {
        $url = str_starts_with($path, 'http') ? $path : $this->base.'/'.ltrim($path, '/');

        $response = Http::withHeaders([
            'User-Agent' => (string) config('hb.user_agent'),
            'Accept' => 'text/html,application/xhtml+xml',
        ])->timeout(60)->retry(2, 800)->get($url);

        if (! $response->successful()) {
            throw new RuntimeException('HTTP '.$response->status().' for '.$url);
        }

        return $response;
    }

    private function fetchHtml(string $path): string
    {
        return $this->request($path)->body();
    }

    private function fetchJson(string $url, array $query): array
    {
        $response = Http::withHeaders([
            'User-Agent' => (string) config('hb.user_agent'),
            'Accept' => 'application/json',
        ])->timeout(90)->retry(2, 800)->get($url, $query);

        if (! $response->successful()) {
            throw new RuntimeException('HTTP '.$response->status().' for '.$url.'?'.http_build_query($query));
        }

        $decoded = json_decode($response->body(), true, 512, JSON_INVALID_UTF8_SUBSTITUTE);

        if (! is_array($decoded)) {
            throw new RuntimeException('Invalid JSON from '.$url.'?'.http_build_query($query));
        }

        return $decoded;
    }

    private function absoluteUrl(string $path): string
    {
        if (preg_match('#^https?://#i', $path)) {
            return $path;
        }

        return $this->base.'/'.ltrim($path, '/');
    }

    private function decimal(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        $clean = preg_replace('/[^0-9.\-]/', '', (string) $value);

        return is_numeric($clean) ? (float) $clean : null;
    }

    private function cleanString(string $value): string
    {
        $value = trim($value);

        if ($value === '') {
            return '';
        }

        if (! mb_check_encoding($value, 'UTF-8')) {
            $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
        }

        return $value;
    }

    private function pause(): void
    {
        if ($this->delayMs > 0) {
            usleep($this->delayMs * 1000);
        }
    }
}

