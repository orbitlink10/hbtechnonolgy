<?php

namespace App\Console\Commands;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Redirect;
use App\Services\HtmlSanitizer;
use App\Services\SitemapService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class HbCatalogueImport extends Command
{
    protected $signature = 'hb:catalogue:import
        {--file= : Catalogue snapshot path}
        {--images= : Image manifest path}
        {--apply : Write the import (default is a dry-run report)}
        {--archive-non-source : Archive published products, brands and categories that are not in this HB source}
        {--adopt-conflicts : Update an existing product that matches only by slug or SKU (use with care)}
        {--skip-redirects : Do not create source URL redirects}
        {--limit= : Import only the first N products (testing)}';

    protected $description = 'Preview or import the HB Technology catalogue idempotently, with conflict reporting and source URL redirects';

    private array $report = [];

    private array $conflicts = [];

    private bool $apply = false;

    private bool $adopt = false;

    private int $limit = 0;

    public function handle(HtmlSanitizer $sanitizer, SitemapService $sitemaps): int
    {
        $this->apply = (bool) $this->option('apply');
        $this->adopt = (bool) $this->option('adopt-conflicts');
        $this->limit = (int) $this->option('limit');

        $snapshotPath = $this->option('file') ?: storage_path('app/imports/hb/catalogue.json');
        $imagesPath = $this->option('images') ?: storage_path('app/imports/hb/images.json');

        if (! File::exists($snapshotPath)) {
            $this->error('Snapshot not found: '.$snapshotPath);

            return self::FAILURE;
        }

        $snapshot = json_decode((string) File::get($snapshotPath), true);

        if (! is_array($snapshot) || empty($snapshot['products'])) {
            $this->error('The snapshot is invalid or contains no products.');

            return self::FAILURE;
        }

        $images = File::exists($imagesPath)
            ? json_decode((string) File::get($imagesPath), true)
            : ['products' => [], 'brands' => [], 'categories' => []];

        $this->report = [
            'meta' => [
                'mode' => $this->apply ? 'apply' : 'dry-run',
                'snapshot' => $snapshotPath,
                'images' => $imagesPath,
                'source' => $snapshot['meta']['source'] ?? config('hb.source_base'),
                'started_at' => now()->toIso8601String(),
                'archive_non_source' => (bool) $this->option('archive-non-source'),
            ],
            'summary' => [],
            'categories' => [],
            'brands' => [],
            'products' => [],
            'conflicts' => [],
            'price_changes' => [],
            'missing_images' => [],
            'missing_prices' => [],
            'redirects' => [],
        ];

        $sourceProducts = array_slice($snapshot['products'], 0, $this->limit > 0 ? $this->limit : null);
        $sourceIds = array_map(fn ($product) => (int) $product['source_id'], $sourceProducts);
        $slugs = array_map(fn ($product) => (string) $product['slug'], $sourceProducts);
        $skus = array_map(fn ($product) => 'HB-'.$product['source_id'], $sourceProducts);
        $urls = array_map(fn ($product) => Redirect::normalisePath((string) $product['source_url']), $sourceProducts);

        $existingBySourceId = Product::withTrashed()->whereIn('source_id', $sourceIds)->get()->keyBy('source_id');
        $existingBySlug = Product::withTrashed()->whereIn('slug', $slugs)->get()->keyBy('slug');
        $existingBySku = Product::withTrashed()->whereIn('sku', $skus)->get()->keyBy('sku');
        $existingByUrl = Product::withTrashed()->whereNotNull('source_url')->get()
            ->keyBy(fn (Product $product) => Redirect::normalisePath((string) $product->source_url));

        $snapshotCategories = collect($snapshot['categories'] ?? [])->keyBy('key');
        $categoryDefinitions = collect(config('hb.categories', []))->map(function (array $definition) use ($snapshotCategories) {
            $source = $snapshotCategories[$definition['key']] ?? [];

            return array_merge($definition, [
                'source_url' => $source['source_url'] ?? $definition['source_path'],
                'source_page_id' => $source['source_page_id'] ?? null,
            ]);
        })->keyBy('key');
        $brands = collect($snapshot['brands'] ?? [])->keyBy('slug');
        $categoryProducts = $snapshot['category_products'] ?? [];
        $productCategories = $snapshot['product_categories'] ?? [];

        $categoryPlans = $this->planCategories($categoryDefinitions->all(), $images);
        $brandPlans = $this->planBrands($brands->values()->all(), $images);
        $productPlans = $this->planProducts(
            $sourceProducts,
            $existingBySourceId,
            $existingBySlug,
            $existingBySku,
            $existingByUrl,
            $categoryDefinitions->all(),
            $productCategories,
            $images
        );

        $this->report['summary'] = [
            'source_products' => count($snapshot['products']),
            'planned_products' => count($productPlans),
            'source_categories' => count($categoryDefinitions),
            'source_brands' => count($brands),
            'create_products' => collect($productPlans)->where('action', 'create')->count(),
            'update_products' => collect($productPlans)->where('action', 'update')->count(),
            'conflict_products' => collect($productPlans)->where('action', 'conflict')->count(),
            'create_categories' => collect($categoryPlans)->where('action', 'create')->count(),
            'update_categories' => collect($categoryPlans)->where('action', 'update')->count(),
            'create_brands' => collect($brandPlans)->where('action', 'create')->count(),
            'update_brands' => collect($brandPlans)->where('action', 'update')->count(),
            'missing_images' => collect($productPlans)->filter(fn ($plan) => $plan['has_image'] === false)->count(),
            'missing_prices' => collect($productPlans)->filter(fn ($plan) => $plan['has_price'] === false)->count(),
            'category_memberships' => array_sum(array_map('count', $categoryProducts)),
        ];

        $this->report['categories'] = $categoryPlans;
        $this->report['brands'] = $brandPlans;
        $this->report['products'] = $productPlans;

        if (! $this->apply) {
            $this->writeReport();
            $this->renderSummary($productPlans);

            return self::SUCCESS;
        }

        $categoryContext = $this->importCategories($categoryPlans, $categoryDefinitions->all(), $images, $sanitizer);
        $brandContext = $this->importBrands($brandPlans, $images);
        $this->importProducts($productPlans, $categoryContext, $brandContext, $categoryDefinitions->all(), $images, $sanitizer);

        if ($this->option('archive-non-source')) {
            if ($this->limit > 0) {
                $this->warn('Skipping --archive-non-source because --limit is set.');
            } else {
                $this->archiveNonSource($sourceIds, $categoryDefinitions->pluck('source_url')->all());
            }
        }

        if (! $this->option('skip-redirects')) {
            $this->importRedirects($productPlans, $categoryDefinitions->all());
        }

        $this->flushCaches($sitemaps);
        $this->writeReport();
        $this->renderSummary($productPlans);

        return self::SUCCESS;
    }

    private function planCategories(array $definitions, array $images): array
    {
        $plans = [];
        $existingByUrl = Category::withTrashed()->whereNotNull('source_url')->get()
            ->keyBy(fn (Category $category) => Redirect::normalisePath((string) $category->source_url));
        $existingBySlug = Category::withTrashed()->whereIn('slug', array_column($definitions, 'slug'))->get()->keyBy('slug');

        foreach ($definitions as $definition) {
            $sourceUrl = $definition['source_url'] ?? $definition['source_path'];
            $existing = $existingByUrl[Redirect::normalisePath($sourceUrl)] ?? $existingBySlug[$definition['slug']] ?? null;
            $image = $images['categories'][$definition['slug']] ?? null;
            $content = config('hb.category_content.'.$definition['key'], []);

            $plans[] = [
                'key' => $definition['key'],
                'name' => $definition['name'],
                'slug' => $definition['slug'],
                'parent' => $definition['parent'],
                'source_url' => $sourceUrl,
                'source_path' => $definition['source_path'],
                'destination_url' => '/categories/'.$definition['slug'],
                'action' => $existing ? 'update' : 'create',
                'existing_id' => $existing?->id,
                'image_path' => $image['path'] ?? null,
                'description' => $content['description'] ?? null,
                'meta_title' => $content['meta_title'] ?? null,
                'meta_description' => $content['meta_description'] ?? null,
                'buying_advice' => $content['buying_advice'] ?? null,
                'position' => $definition['position'],
            ];
        }

        return $plans;
    }

    private function planBrands(array $brands, array $images): array
    {
        $plans = [];
        $slugs = array_column($brands, 'slug');
        $existingBySlug = Brand::withTrashed()->whereIn('slug', $slugs)->get()->keyBy('slug');
        $existingByUrl = Brand::withTrashed()->whereNotNull('source_url')->get()
            ->keyBy(fn (Brand $brand) => Redirect::normalisePath((string) $brand->source_url));

        foreach ($brands as $index => $brand) {
            $sourceUrl = $brand['source_url'] ?? '/brands/'.$brand['slug'];
            $existing = $existingByUrl[$sourceUrl] ?? $existingBySlug[$brand['slug']] ?? null;
            $logo = $images['brands'][$brand['slug']] ?? null;

            $plans[] = [
                'slug' => $brand['slug'],
                'name' => $brand['name'],
                'source_url' => $sourceUrl,
                'destination_url' => '/brands/'.$brand['slug'],
                'action' => $existing ? 'update' : 'create',
                'existing_id' => $existing?->id,
                'logo_path' => $logo['path'] ?? null,
                'logo_source_url' => $logo['source_url'] ?? null,
                'position' => $index,
                'source_total' => $brand['source_total'] ?? null,
            ];
        }

        return $plans;
    }

    private function planProducts(
        array $sourceProducts,
        $existingBySourceId,
        $existingBySlug,
        $existingBySku,
        $existingByUrl,
        array $categoryDefinitions,
        array $productCategories,
        array $images
    ): array {
        $plans = [];
        $usedSlugs = [];
        $categoryKeys = array_column($categoryDefinitions, 'key');

        foreach ($sourceProducts as $product) {
            $sourceId = (int) $product['source_id'];
            $sku = 'HB-'.$sourceId;
            $slug = $this->destinationSlug($product, $usedSlugs);
            $usedSlugs[$slug] = true;
            $sourceUrl = Redirect::normalisePath((string) $product['source_url']);
            $existing = $existingBySourceId[$sourceId] ?? $existingByUrl[$sourceUrl] ?? null;
            $action = 'create';
            $warnings = $product['warnings'] ?? [];
            $selectedCategories = array_values(array_intersect($categoryKeys, (array) ($productCategories[$sourceId] ?? [])));

            if ($slug !== ($product['slug'] ?? '')) {
                $warnings[] = 'destination_slug_adjusted_for_uniqueness_or_length';
            }

            if ($existing === null) {
                if (isset($existingBySku[$sku])) {
                    $existing = $existingBySku[$sku];
                    $action = 'conflict';
                    $warnings[] = 'sku_exists_without_matching_source';
                } elseif (isset($existingBySlug[$slug])) {
                    $existing = $existingBySlug[$slug];
                    if ($this->adopt) {
                        $action = 'update';
                        $warnings[] = 'adopted_existing_product_by_slug';
                    } else {
                        $action = 'conflict';
                        $warnings[] = 'slug_exists_without_matching_source';
                    }
                }
            } else {
                $action = 'update';

                if ($existing->trashed()) {
                    $warnings[] = 'existing_product_was_soft_deleted';
                }

                if ($existing->source_id && (int) $existing->source_id !== $sourceId) {
                    $action = 'conflict';
                    $warnings[] = 'source_id_mismatch';
                }
            }

            if ($selectedCategories === []) {
                $warnings[] = 'no_source_category_assignment';
            }

            $hasPrice = (int) ($product['price_inclusive_minor'] ?? 0) > 0;
            $mainImage = $images['products'][$sourceId]['main'] ?? null;
            $hasImage = is_array($mainImage) && ! empty($mainImage['path']);

            if (! $hasPrice) {
                $this->report['missing_prices'][] = [
                    'source_id' => $sourceId,
                    'source_url' => $product['source_url'] ?? null,
                ];
            }

            if (! $hasImage) {
                $this->report['missing_images'][] = [
                    'source_id' => $sourceId,
                    'source_url' => $product['source_url'] ?? null,
                    'reason' => $product['image_url'] ?? null ? 'image_not_downloaded' : 'source_has_no_image',
                ];
            }

            $priceChanged = $existing && $existing->price_minor !== ($hasPrice ? (int) $product['price_inclusive_minor'] : null);

            if ($priceChanged) {
                $this->report['price_changes'][] = [
                    'source_id' => $sourceId,
                    'product' => $product['name'],
                    'source_url' => $product['source_url'] ?? null,
                    'old_price_minor' => $existing->price_minor,
                    'new_price_minor' => $hasPrice ? (int) $product['price_inclusive_minor'] : null,
                ];
            }

            if ($action === 'conflict') {
                $conflicts = array_values(array_filter($warnings, fn ($warning) => str_contains($warning, 'exists') || str_contains($warning, 'mismatch')));
                $this->conflicts[] = [
                    'source_id' => $sourceId,
                    'product' => $product['name'],
                    'source_url' => $product['source_url'] ?? null,
                    'existing_product_id' => $existing?->id,
                    'existing_sku' => $existing?->sku,
                    'reason' => $conflicts ?: $warnings,
                ];
            }

            $plans[] = [
                'source_id' => $sourceId,
                'name' => $product['name'],
                'slug' => $slug,
                'sku' => $sku,
                'source_url' => $product['source_url'] ?? null,
                'source_path' => parse_url((string) ($product['source_url'] ?? ''), PHP_URL_PATH),
                'destination_url' => '/products/'.$slug,
                'action' => $action,
                'existing_id' => $existing?->id,
                'brand' => $product['brand'] ?? null,
                'brand_name' => $product['brand_name'] ?? null,
                'categories' => $selectedCategories,
                'category_names' => array_values(array_filter(array_map(
                    fn ($key) => collect($categoryDefinitions)->firstWhere('key', $key)['name'] ?? null,
                    $selectedCategories
                ))),
                'has_price' => $hasPrice,
                'price_minor' => $hasPrice ? (int) $product['price_inclusive_minor'] : null,
                'price_exclusive_minor' => $product['price_exclusive_minor'] ?? null,
                'has_image' => $hasImage,
                'image_path' => $mainImage['path'] ?? null,
                'image_source_url' => $mainImage['source_url'] ?? null,
                'warnings' => array_values(array_unique($warnings)),
                'source' => $product,
            ];
        }

        $this->report['conflicts'] = $this->conflicts;

        return $plans;
    }

    private function destinationSlug(array $product, array $usedSlugs): string
    {
        $slug = trim((string) ($product['slug'] ?? ''));

        if ($slug === '') {
            $slug = Str::slug((string) ($product['name'] ?? 'product'));
        }

        if (mb_strlen($slug) > 235) {
            $slug = rtrim(mb_substr($slug, 0, 235), '-');
        }

        if ($slug === '') {
            $slug = 'product-'.$product['source_id'];
        }

        if (isset($usedSlugs[$slug])) {
            $slug = $slug.'-'.$product['source_id'];
        }

        return $slug;
    }

    private function archiveNonSource(array $sourceIds, array $sourceUrls): void
    {
        $archived = Product::withoutEvents(function () use ($sourceIds) {
            return Product::query()
                ->where('status', Product::STATUS_PUBLISHED)
                ->where(function ($query) use ($sourceIds) {
                    $query->whereNull('source_id');
                    if ($sourceIds !== []) {
                        $query->orWhereNotIn('source_id', $sourceIds);
                    }
                })
                ->update([
                    'status' => Product::STATUS_ARCHIVED,
                    'is_indexable' => false,
                    'robots' => 'noindex,nofollow',
                    'published_at' => null,
                    'updated_at' => now(),
                ]);
        });

        $deactivatedCategories = Category::withoutEvents(function () use ($sourceUrls) {
            return Category::query()
                ->where(function ($query) use ($sourceUrls) {
                    $query->whereNull('source_url');
                    if ($sourceUrls !== []) {
                        $query->orWhereNotIn('source_url', $sourceUrls);
                    }
                })
                ->update([
                    'is_active' => false,
                    'is_indexable' => false,
                    'show_in_menu' => false,
                    'updated_at' => now(),
                ]);
        });

        $brandSlugs = array_keys(config('hb.brands', []));
        $deactivatedBrands = Brand::withoutEvents(function () use ($brandSlugs) {
            return Brand::query()
                ->whereNotIn('slug', $brandSlugs)
                ->update([
                    'is_active' => false,
                    'is_indexable' => false,
                    'updated_at' => now(),
                ]);
        });

        $this->report['summary']['archived_non_source_products'] = $archived;
        $this->report['summary']['deactivated_non_source_categories'] = $deactivatedCategories;
        $this->report['summary']['deactivated_non_source_brands'] = $deactivatedBrands;
        $this->line(sprintf(
            'Archived %d non-source products; deactivated %d categories and %d brands.',
            $archived,
            $deactivatedCategories,
            $deactivatedBrands
        ));
    }

    private function importCategories(array $plans, array $definitions, array $images, HtmlSanitizer $sanitizer): array
    {
        $context = [];

        foreach ($plans as $plan) {
            $parentId = $plan['parent'] ? ($context[$plan['parent']]->id ?? null) : null;
            $category = $plan['existing_id'] ? Category::withTrashed()->find($plan['existing_id']) : null;

            $attributes = [
                'parent_id' => $parentId,
                'name' => $plan['name'],
                'slug' => $plan['slug'],
                'short_name' => $plan['name'],
                'description' => $plan['description'],
                'buying_advice' => $plan['buying_advice'] ? $sanitizer->clean($plan['buying_advice']) : null,
                'image_path' => $plan['image_path'],
                'meta_title' => $plan['meta_title'],
                'meta_description' => $plan['meta_description'],
                'is_indexable' => true,
                'is_active' => true,
                'show_in_menu' => true,
                'position' => $plan['position'],
                'source_url' => $plan['source_url'],
            ];

            if ($category) {
                Category::withoutEvents(fn () => $category->forceFill($attributes)->save());
                if ($category->trashed()) {
                    $category->restore();
                }
            } else {
                $category = Category::withoutEvents(fn () => Category::create($attributes));
            }

            $context[$plan['key']] = $category;
        }

        return $context;
    }

    private function importBrands(array $plans, array $images): array
    {
        $context = [];

        foreach ($plans as $plan) {
            $brand = $plan['existing_id'] ? Brand::withTrashed()->find($plan['existing_id']) : null;

            $attributes = [
                'name' => $plan['name'],
                'slug' => $plan['slug'],
                'logo_path' => $plan['logo_path'],
                'description' => 'Shop genuine '.$plan['name'].' products available from HB Technology in Kenya.',
                'intro' => null,
                'is_indexable' => true,
                'is_active' => true,
                'position' => $plan['position'],
                'source_url' => $plan['source_url'],
            ];

            if ($brand) {
                Brand::withoutEvents(fn () => $brand->forceFill($attributes)->save());
                if ($brand->trashed()) {
                    $brand->restore();
                }
            } else {
                $brand = Brand::withoutEvents(fn () => Brand::create($attributes));
            }

            $context[$plan['slug']] = $brand;
        }

        return $context;
    }

    private function importProducts(array $plans, array $categoryContext, array $brandContext, array $definitions, array $images, HtmlSanitizer $sanitizer): void
    {
        $categoryMap = collect($definitions)->keyBy('key');
        $processed = 0;

        foreach ($plans as $index => $plan) {
            if ($plan['action'] === 'conflict') {
                continue;
            }

            /** @var array $source */
            $source = $plan['source'];
            $selected = $this->specificCategoryKeys($plan['categories'], $categoryMap);

            if ($selected === []) {
                $selected = $plan['categories'];
            }

            $primaryKey = $selected[0] ?? null;
            $primaryCategoryId = $primaryKey ? ($categoryContext[$primaryKey]->id ?? null) : null;
            $attached = [];

            foreach ($selected as $position => $key) {
                if (isset($categoryContext[$key])) {
                    $attached[$categoryContext[$key]->id] = [
                        'is_primary' => $key === $primaryKey,
                        'position' => $position,
                    ];
                }
            }

            $brandId = $plan['brand'] ? ($brandContext[$plan['brand']]->id ?? null) : null;
            $attributes = $this->productAttributes($source, $plan, $primaryCategoryId, $brandId, $sanitizer);
            $product = $plan['existing_id'] ? Product::withTrashed()->find($plan['existing_id']) : null;

            try {
                DB::transaction(function () use (&$product, $attributes, $attached, $source, $images, $plan) {
                    if ($product) {
                        Product::withoutEvents(fn () => $product->forceFill($attributes)->save());
                        if ($product->trashed()) {
                            $product->restore();
                        }
                    } else {
                        $product = Product::withoutEvents(fn () => Product::create($attributes));
                    }

                    $product->categories()->sync($attached);
                    $this->syncImages($product, $source, $images);
                });
            } catch (\Throwable $exception) {
                $this->conflicts[] = [
                    'source_id' => $plan['source_id'],
                    'product' => $plan['name'],
                    'reason' => ['database_error: '.$exception->getMessage()],
                ];
                $this->report['products'][$index]['action'] = 'error';
                $this->report['products'][$index]['warnings'][] = 'database_error';
                continue;
            }

            $processed++;

            if ($processed % 50 === 0) {
                $this->line('  Imported products: '.$processed);
            }
        }

        $this->report['conflicts'] = $this->conflicts;
        $this->report['summary']['imported_products'] = $processed;
    }

    private function productAttributes(array $source, array $plan, ?int $primaryCategoryId, ?int $brandId, HtmlSanitizer $sanitizer): array
    {
        $name = $this->limitText($this->cleanSourceText($this->plainText((string) ($source['name'] ?? ''))), 220);
        $descriptionHtml = $this->cleanSourceText((string) ($source['description_html'] ?: $source['overview_html']));
        $plain = $this->plainText($descriptionHtml);
        $description = $sanitizer->clean($descriptionHtml);
        $shortDescription = $this->limitText($this->cleanSourceText((string) ($source['excerpt'] ?: $plain)), 500);
        $metaDescription = trim($this->cleanSourceText((string) ($source['meta_description'] ?? '')));

        if ($metaDescription === '') {
            $metaDescription = Str::limit($shortDescription, 155);
        }

        $metaDescription = $this->limitText($metaDescription, 320);
        $model = $this->extractModelCode($name);
        $warranty = $this->extractWarranty($plain);
        $condition = $this->extractCondition($name, $plain);
        $price = $plan['price_minor'];
        $priceOnRequest = ! $price;
        $publishedAt = $this->sourceDate($source['source_created_at'] ?? null);
        $sourceNotes = sprintf(
            'Imported from %s (source page ID %d) on %s. Source price: KES %s excl. VAT / KES %s incl. VAT. Source availability: %s. The source does not publish a SKU or stock quantity; %s is a stable internal SKU.',
            $source['source_url'] ?? 'source page',
            $source['source_id'] ?? 0,
            now()->toDateString(),
            number_format((int) ($source['price_exclusive_minor'] ?? 0) / 100, 2, '.', ','),
            number_format((int) ($source['price_inclusive_minor'] ?? 0) / 100, 2, '.', ','),
            ! empty($source['availability']) ? 'shown as available' : 'shown as unavailable',
            'HB-'.($source['source_id'] ?? 0)
        );

        if (! empty($plan['warnings'])) {
            $sourceNotes .= ' Import warnings: '.implode(', ', $plan['warnings']).'.';
        }

        return [
            'source_id' => (int) $source['source_id'],
            'source_url' => $source['source_url'] ?? null,
            'sku' => 'HB-'.$source['source_id'],
            'name' => $name,
            'slug' => $plan['slug'],
            'model' => $model,
            'mpn' => $model,
            'brand_id' => $brandId,
            'primary_category_id' => $primaryCategoryId,
            'product_type' => 'simple',
            'status' => Product::STATUS_PUBLISHED,
            'published_at' => $publishedAt,
            'short_description' => $shortDescription !== '' ? $shortDescription : null,
            'description' => $description !== '' ? $description : null,
            'price_minor' => $priceOnRequest ? null : $price,
            'price_on_request' => $priceOnRequest,
            'tax_inclusive' => true,
            'stock_quantity' => 0,
            'reserved_quantity' => 0,
            'stock_status' => ! empty($source['availability']) ? 'in_stock' : 'out_of_stock',
            'allow_oversell' => ! empty($source['availability']),
            'is_featured' => ! empty($source['featured']),
            'is_indexable' => true,
            'meta_title' => null,
            'meta_description' => $metaDescription !== '' ? $metaDescription : null,
            'warranty_text' => $warranty,
            'returns_text' => null,
            'source_notes' => $sourceNotes,
            'search_terms' => $this->limitText(implode(' ', array_filter([
                $name,
                $source['brand_name'] ?? null,
                $model,
                'price in Kenya',
                'HB Technology',
            ])), 2000),
            'merchant_review' => array_filter([
                'condition' => $condition,
                'source' => 'hbtechnology.co.ke',
            ], fn ($value) => $value !== null),
            'approved_at' => now(),
            'updated_at' => now(),
        ];
    }

    private function syncImages(Product $product, array $source, array $images): void
    {
        $entry = $images['products'][$source['source_id']] ?? null;
        $keep = [];

        if (is_array($entry) && ! empty($entry['main']['path'])) {
            $main = $entry['main'];
            $image = ProductImage::query()->where('product_id', $product->id)
                ->where('source_url', $main['source_url'] ?? null)
                ->first();

            if (! $image) {
                $image = ProductImage::query()->where('product_id', $product->id)
                    ->where('path', $main['path'])
                    ->first();
            }

            $attributes = [
                'path' => $main['path'],
                'alt' => $this->limitText($product->name, 220),
                'title' => $this->limitText($product->name, 220),
                'width' => $main['width'] ?? null,
                'height' => $main['height'] ?? null,
                'size_bytes' => $main['size'] ?? null,
                'mime' => $main['mime'] ?? null,
                'is_primary' => true,
                'position' => 0,
                'source_url' => $main['source_url'] ?? null,
                'credit' => $main['credit'] ?? 'HB Technology catalogue image',
                'rights_note' => $main['rights_note'] ?? null,
            ];

            if ($image) {
                $image->forceFill($attributes)->save();
            } else {
                $image = ProductImage::query()->create($attributes + ['product_id' => $product->id]);
            }

            $keep[] = $image->id;
            $product->forceFill(['og_image_path' => $main['path']])->saveQuietly();

            foreach ($entry['gallery'] ?? [] as $index => $gallery) {
                if (empty($gallery['path'])) {
                    continue;
                }

                $galleryImage = ProductImage::query()->where('product_id', $product->id)
                    ->where('path', $gallery['path'])
                    ->first();

                $galleryAttributes = [
                    'path' => $gallery['path'],
                    'alt' => $this->limitText($product->name.' image '.($index + 2), 220),
                    'title' => $this->limitText($product->name, 220),
                    'width' => $gallery['width'] ?? null,
                    'height' => $gallery['height'] ?? null,
                    'size_bytes' => $gallery['size'] ?? null,
                    'mime' => $gallery['mime'] ?? null,
                    'is_primary' => false,
                    'position' => $index + 1,
                    'source_url' => $gallery['source_url'] ?? null,
                    'credit' => $gallery['credit'] ?? 'HB Technology catalogue image',
                    'rights_note' => $gallery['rights_note'] ?? null,
                ];

                if ($galleryImage) {
                    $galleryImage->forceFill($galleryAttributes)->save();
                    $keep[] = $galleryImage->id;
                } else {
                    $keep[] = ProductImage::query()->create($galleryAttributes + ['product_id' => $product->id])->id;
                }
            }

            ProductImage::query()
                ->where('product_id', $product->id)
                ->whereNotNull('source_url')
                ->when($keep !== [], fn ($query) => $query->whereNotIn('id', $keep))
                ->delete();
        }
    }

    private function importRedirects(array $productPlans, array $definitions): void
    {
        $created = 0;
        $updated = 0;
        $skipped = 0;
        $reserved = (array) config('hb.reserved_paths', []);

        foreach ($productPlans as $plan) {
            if ($plan['action'] === 'conflict') {
                $skipped++;
                continue;
            }

            $path = Redirect::normalisePath((string) ($plan['source_path'] ?: $plan['source_url']));
            $firstSegment = explode('/', ltrim($path, '/'))[0] ?? '';

            if ($path === '/' || $path === $plan['destination_url'] || in_array($firstSegment, $reserved, true)) {
                $skipped++;
                continue;
            }

            $result = $this->upsertRedirect($path, $plan['destination_url']);
            $created += $result === 'created' ? 1 : 0;
            $updated += $result === 'updated' ? 1 : 0;
            $skipped += $result === 'skipped' ? 1 : 0;
        }

        foreach ($definitions as $definition) {
            foreach ((array) ($definition['redirects'] ?? []) as $from) {
                $from = Redirect::normalisePath($from);
                $to = '/categories/'.$definition['slug'];

                if ($from === $to) {
                    continue;
                }

                $result = $this->upsertRedirect($from, $to);
                $created += $result === 'created' ? 1 : 0;
                $updated += $result === 'updated' ? 1 : 0;
                $skipped += $result === 'skipped' ? 1 : 0;
            }
        }

        $this->report['redirects'] = [
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
            'product_coverage' => count($productPlans) > 0
                ? round(collect($productPlans)->where('action', '!=', 'conflict')->count() / count($productPlans) * 100, 1)
                : 0,
        ];

        $this->line(sprintf('Redirects: %d created, %d updated, %d skipped.', $created, $updated, $skipped));
    }

    private function upsertRedirect(string $from, string $to): string
    {
        if ($from === '' || $from === '/' || $from === $to) {
            return 'skipped';
        }

        $existing = Redirect::query()->where('from_path', $from)->first();

        if ($existing) {
            if ($existing->to_path === $to && (int) $existing->status_code === 301 && $existing->is_active) {
                return 'unchanged';
            }

            $existing->update([
                'to_path' => $to,
                'status_code' => 301,
                'is_active' => true,
                'note' => 'HB catalogue migration',
            ]);

            return 'updated';
        }

        $target = Redirect::query()->where('from_path', $to)->where('is_active', true)->first();

        if ($target) {
            if ($target->status_code === 410) {
                return 'skipped';
            }

            $next = Redirect::query()->where('from_path', $target->to_path)->where('is_active', true)->first();

            if (! $next) {
                $to = $target->to_path;
            }
        }

        Redirect::query()->create([
            'from_path' => $from,
            'to_path' => $to,
            'status_code' => 301,
            'is_active' => true,
            'note' => 'HB catalogue migration',
        ]);

        return 'created';
    }

    private function specificCategoryKeys(array $keys, $categoryMap): array
    {
        $ancestors = [];

        foreach ($keys as $key) {
            $parent = $categoryMap[$key]['parent'] ?? null;

            while ($parent) {
                $ancestors[$parent] = true;
                $parent = $categoryMap[$parent]['parent'] ?? null;
            }
        }

        $keep = array_values(array_filter($keys, fn ($key) => ! isset($ancestors[$key])));
        usort($keep, function ($a, $b) use ($categoryMap) {
            $depthA = $this->categoryDepth($a, $categoryMap);
            $depthB = $this->categoryDepth($b, $categoryMap);

            return $depthB <=> $depthA ?: (($categoryMap[$a]['position'] ?? 0) <=> ($categoryMap[$b]['position'] ?? 0));
        });

        return $keep;
    }

    private function categoryDepth(string $key, $categoryMap): int
    {
        $depth = 0;
        $parent = $categoryMap[$key]['parent'] ?? null;

        while ($parent) {
            $depth++;
            $parent = $categoryMap[$parent]['parent'] ?? null;
        }

        return $depth;
    }

    private function extractModelCode(string $name): ?string
    {
        if (preg_match('/\(([A-Z0-9][A-Z0-9\-]{2,24})\)\s*$/i', $name, $match)) {
            $code = strtoupper($match[1]);

            if (preg_match('/\d/', $code) && ! in_array($code, ['2-IN-1', 'AIO', 'UPS', 'USB', 'WIFI', '3.5MM', '4G', '5G'], true)) {
                return $code;
            }
        }

        $tokens = preg_split('/\s+/', trim($name));
        $last = trim((string) end($tokens), " \t\n\r\0\x0B.,;:()[]");
        $last = rtrim($last, '"');

        if (
            preg_match('/^(?=.*[A-Z])(?=.*\d)[A-Z0-9\-]{5,24}$/i', $last)
            && ! preg_match('/^(?:\d+(?:GB|TB|MM|CM|HZ|W|VA|MAH)|RTX\d*|GTX\d*|WINDOWS.*|INTEL.*|AMD.*|CORE.*|RYZEN.*|WIFI.*|USB.*|HDMI.*|DDR\d*|PCIE\d*)$/i', $last)
        ) {
            return strtoupper($last);
        }

        return null;
    }

    private function extractWarranty(string $plain): ?string
    {
        if (! preg_match('/warranty\s*:\s*([^\.]{2,120})/i', $plain, $match)) {
            return null;
        }

        $value = trim(preg_replace('/\s+/', ' ', $match[1]));
        $value = preg_replace('/\b(related products?|shop by brand)\b.*$/i', '', $value);
        $value = trim($value, " \t\n\r\0\x0B-–—:");

        return $value !== '' ? $this->limitText($value, 255) : null;
    }

    private function extractCondition(string $name, string $plain): ?string
    {
        $nameLower = mb_strtolower($name);
        $plainLower = mb_strtolower($plain);

        if (str_contains($nameLower, 'refurbished') || str_contains($nameLower, 'ex-uk')) {
            return 'refurbished';
        }

        if (preg_match('/condition\s*:\s*refurbished\b/', $plainLower)) {
            return 'refurbished';
        }

        if (preg_match('/condition\s*:\s*used\b/', $plainLower)) {
            return 'used';
        }

        if (preg_match('/condition\s*:\s*brand new\b/', $plainLower) || str_contains($nameLower, 'brand new')) {
            return 'new';
        }

        return null;
    }

    private function sourceDate(?string $value): Carbon
    {
        try {
            $date = $value ? Carbon::parse($value) : now();
        } catch (\Throwable) {
            $date = now();
        }

        return $date->isFuture() ? now() : $date;
    }

    private function plainText(string $html): string
    {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    private function cleanSourceText(string $text): string
    {
        if ($text === '') {
            return '';
        }

        // Some legacy source records contain UTF-8 replacement characters where
        // apostrophes, trademark symbols, dashes and inch marks were lost. These
        // replacements are deliberately limited to unambiguous punctuation and
        // brand-symbol patterns; they do not invent specifications or values.
        $text = preg_replace('/\x{FFFD}\?Ts/u', '’', $text) ?? $text;
        $text = preg_replace('/\x{FFFD}\?T/u', '’', $text) ?? $text;
        $text = preg_replace('/\x{FFFD}\?"/u', '—', $text) ?? $text;
        $text = preg_replace('/\x{FFFD}\?3/u', '″', $text) ?? $text;
        $text = preg_replace('/\x{FFFD}\?`/u', '-', $text) ?? $text;
        $text = preg_replace('/Core\s*\x{FFFD}\s*,\s*\x{FFFD}/u', 'Core™', $text) ?? $text;
        $text = preg_replace('/Arc\s*\x{FFFD}\s*,\s*\x{FFFD}/u', 'Arc™', $text) ?? $text;
        $text = preg_replace('/\x{FFFD}\s*,\s*\x{FFFD}/u', '™', $text) ?? $text;
        $text = preg_replace('/\x{FFFD}\?/u', ' ', $text) ?? $text;
        $text = preg_replace('/\x{FFFD}+/u', '', $text) ?? $text;
        $text = preg_replace('/\b(Kenya|manufacturer|company|user|device|product|it)\?s\b/iu', '$1’s', $text) ?? $text;
        $text = preg_replace('/(?<=\d)\s*A-\s*(?=\d)/u', ' × ', $text) ?? $text;
        $text = str_replace(
            ['IntelAr', 'Intelr', 'IrisAr', 'Irisr', 'GorillaAr', 'BluetoothAr', 'CoreT', 'ArcT'],
            ['Intel®', 'Intel®', 'Iris®', 'Iris®', 'Gorilla®', 'Bluetooth®', 'Core™', 'Arc™'],
            $text
        );

        return trim(preg_replace('/[ \t]+/u', ' ', $text) ?? $text);
    }

    private function limitText(string $value, int $length): string
    {
        $value = trim($value);

        return mb_strlen($value) > $length ? rtrim(mb_substr($value, 0, $length - 3)).'...' : $value;
    }

    private function flushCaches(SitemapService $sitemaps): void
    {
        foreach ([
            'tajira.menu.header', 'tajira.menu.footer', 'tajira.nav.header', 'tajira.nav.footer',
            'tajira.brands.active', 'tajira.home.sections', 'tajira.home.featured',
            'tajira.home.categories', 'tajira.footer.pages',
        ] as $key) {
            Cache::forget($key);
        }

        $sitemaps->flush();
    }

    private function writeReport(): void
    {
        $this->report['meta']['finished_at'] = now()->toIso8601String();
        $this->report['conflicts'] = $this->conflicts;
        $this->report['summary']['conflicts'] = count($this->conflicts);

        $report = $this->report;
        $report['products'] = array_map(function (array $plan) {
            unset($plan['source']);

            return $plan;
        }, $report['products']);

        $path = storage_path('app/imports/hb/import-report.json');
        File::ensureDirectoryExists(dirname($path));
        File::put($path, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
        $this->line('Import report: '.$path);
    }

    private function renderSummary(array $productPlans): void
    {
        $this->newLine();
        $this->table(['Metric', 'Value'], collect($this->report['summary'])->map(fn ($value, $key) => [Str::headline($key), $value])->values()->all());

        if ($this->conflicts !== []) {
            $this->warn('Conflicts were found. Resolve them before relying on the imported catalogue:');
            $this->table(
                ['Source ID', 'Product', 'Reason'],
                collect($this->conflicts)->take(15)->map(fn ($conflict) => [
                    $conflict['source_id'] ?? '',
                    Str::limit($conflict['product'] ?? '', 60),
                    implode(', ', (array) ($conflict['reason'] ?? [])),
                ])->all()
            );
        }

        if (! $this->apply) {
            $this->info('Dry run only. Re-run with --apply to write the catalogue.');
        } else {
            $this->info('Catalogue import applied. Review the report and run the verification checks.');
        }
    }
}
