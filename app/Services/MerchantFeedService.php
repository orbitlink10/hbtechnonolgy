<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class MerchantFeedService
{
    public function offers(): Collection
    {
        $records = collect(iterator_to_array($this->records()));
        $duplicates = $records->where('status', 'eligible')->countBy('fields.id')->filter(fn ($count) => $count > 1)->keys();

        return $records->map(function ($record) use ($duplicates) {
            if ($duplicates->contains($record['fields']['id'])) {
                $record['reasons'][] = 'duplicate_feed_id';
                $record['status'] = 'excluded';
            }

            return $record;
        });
    }

    public function records(): \Generator
    {
        foreach (Product::withTrashed()->with(['brand', 'primaryCategory', 'primaryImage', 'variants'])->lazyById(200) as $product) {
            if ($product->product_type === 'variant' && $product->variants->isNotEmpty()) {
                foreach ($product->variants as $variant) {
                    yield $this->assess($product, $variant);
                }
            } else {
                yield $this->assess($product);
            }
        }
    }

    // Reviews bind to identity, imagery and commercial data; stock and sale dates stay live.
    public function fingerprint(Product $product, ?ProductVariant $variant = null): string
    {
        return hash('sha256', json_encode([
            $product->only(['sku', 'name', 'model', 'mpn', 'gtin', 'short_description', 'description',
                'price_minor', 'sale_price_minor', 'price_on_request', 'tax_inclusive', 'product_type']),
            $product->brand?->name, $product->primary_category_id,
            $product->primaryImage?->only(['path', 'width', 'height', 'updated_at']),
            $variant?->only(['sku', 'name', 'mpn', 'gtin', 'price_minor', 'sale_price_minor', 'attributes']),
        ], JSON_THROW_ON_ERROR));
    }

    public static function validGtin(?string $gtin): bool
    {
        if (! $gtin || preg_match('/^0+$/', $gtin) || ! preg_match('/^(?:\d{8}|\d{12}|\d{13}|\d{14})$/D', $gtin)) {
            return false;
        }
        $sum = 0;
        foreach (array_reverse(str_split(substr($gtin, 0, -1))) as $index => $digit) {
            $sum += (int) $digit * ($index % 2 === 0 ? 3 : 1);
        }

        return (10 - $sum % 10) % 10 === (int) substr($gtin, -1);
    }

    public function assess(Product $product, ?ProductVariant $variant = null): array
    {
        $owner = $variant ?? $product;
        $review = $owner->merchant_review ?? [];
        $reasons = [];
        $price = $product->effectivePriceMinor($variant);
        $stock = $variant ? $variant->availableStock() : $product->availableStock();
        $gtin = $variant ? $variant->gtin : $product->gtin;
        $mpn = $variant ? $variant->mpn : $product->mpn;
        $description = trim(html_entity_decode(strip_tags($product->description ?: $product->short_description ?: ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $title = trim((string) ($review['title'] ?? ''));
        $image = $product->primaryImage;
        $link = route('products.show', $product->slug).($variant ? '?variant='.$variant->id : '');

        if ($product->trashed() || ! $product->isPublished()) {
            $reasons[] = 'unpublished';
        }
        if (! $product->is_indexable || str_contains(strtolower($product->robots ?? ''), 'noindex')) {
            $reasons[] = 'not_indexable';
        }
        if ($product->price_on_request) {
            $reasons[] = 'quote_only';
        }
        if (! $price || $price <= 0) {
            $reasons[] = 'missing_actual_selling_price';
        }
        if (! $product->taxInclusive()) {
            $reasons[] = 'tax_exclusive_price_requires_review';
        }
        if ($variant && ! $variant->is_active) {
            $reasons[] = 'inactive_variant';
        }
        if (! in_array($product->product_type, ['simple', 'variant'], true) || ($product->product_type === 'variant' && ! $variant)) {
            $reasons[] = 'unsupported_product_type';
        }
        if ($stock <= 0 && ! $owner->merchant_first_exported_at) {
            $reasons[] = 'initial_launch_out_of_stock';
        }
        if ($stock <= 0 && $product->allow_oversell) {
            $reasons[] = 'backorder_without_verified_dates';
        }
        if (! $product->model || ! $description || ! $product->primaryCategory) {
            $reasons[] = 'incomplete_product_details';
        }
        if (! $product->price_on_request && preg_match('/quotation.only|quote.only|enquiry.only/i', $description)) {
            $reasons[] = 'conflicting_purchase_description';
        }
        if (! $image || ! str_starts_with($image->url(), 'https://') || str_contains(strtolower($image->path), 'placeholder')) {
            $reasons[] = 'missing_https_product_image';
        }
        if ($image && (($image->width ?? 0) < 500 || ($image->height ?? 0) < 500)) {
            $reasons[] = 'image_below_launch_quality_500px';
        }
        if (! str_starts_with($link, 'https://')) {
            $reasons[] = 'product_url_not_https';
        }
        if ($gtin && ! self::validGtin($gtin)) {
            $reasons[] = 'invalid_gtin';
        }
        $absent = ($review['identifiers_absent'] ?? false) === true;
        if ($absent && ($gtin || $mpn)) {
            $reasons[] = 'conflicting_identifier_declaration';
        }
        if (! $absent && ! ($gtin || ($product->brand && $mpn))) {
            $reasons[] = 'manufacturer_identifiers_unverified';
        }
        if ($title === '' || mb_strlen($title) > 150) {
            $reasons[] = 'missing_or_invalid_reviewed_title';
        }
        if (! in_array($review['condition'] ?? '', ['new', 'used', 'refurbished'], true)) {
            $reasons[] = 'condition_unverified';
        }
        foreach (['physical', 'shippable', 'actual_price_verified', 'image_verified', 'online_purchase_verified'] as $flag) {
            if (($review[$flag] ?? false) !== true) {
                $reasons[] = $flag.'_pending';
            }
        }
        if (empty($review['reviewer']) || ! filter_var($review['manufacturer_url'] ?? '', FILTER_VALIDATE_URL)
            || ! str_starts_with($review['manufacturer_url'] ?? '', 'https://')
            || ! hash_equals($this->fingerprint($product, $variant), (string) ($review['fingerprint'] ?? ''))) {
            $reasons[] = 'manufacturer_and_catalogue_review_pending';
        }
        if (! config('tajira.feeds.checkout_verified')) {
            $reasons[] = 'store_checkout_verification_pending';
        }
        $attributes = $variant ? array_intersect_key($variant->attributes ?? [], array_flip(['color', 'size', 'material', 'pattern', 'age_group', 'gender', 'size_type', 'size_system'])) : [];
        if ($variant && empty(array_intersect_key($attributes, array_flip(['color', 'size', 'material', 'pattern', 'age_group', 'gender'])))) {
            $reasons[] = 'unsupported_variant_grouping';
        }

        $fields = [
            'id' => $owner->merchant_feed_id ?: ($variant ? 'variant-'.$variant->id : (mb_strlen($product->sku) <= 50 ? $product->sku : 'product-'.$product->id)),
            'title' => $title, 'description' => mb_substr($description, 0, 5000), 'link' => $link,
            'image_link' => $image?->url(), 'price' => number_format(($price ?? 0) / 100, 2, '.', '').' KES',
            'availability' => $stock > 0 ? 'in_stock' : 'out_of_stock', 'condition' => $review['condition'] ?? null,
            'brand' => $product->brand?->name, 'gtin' => $gtin ?: null, 'mpn' => $mpn ?: null,
            'identifier_exists' => $absent ? 'no' : 'yes',
            'product_type' => $product->primaryCategory ? collect($product->primaryCategory->ancestors())->pluck('name')->push($product->primaryCategory->name)->implode(' > ') : null,
            'google_product_category' => $review['google_product_category'] ?? null,
        ];
        if ($variant) {
            $fields = array_merge($fields, ['item_group_id' => 'product-'.$product->id], $attributes);
        }
        if (mb_strlen($fields['id']) > 50 || $fields['id'] === '') {
            $reasons[] = 'invalid_feed_id';
        }

        return ['product_id' => $product->id, 'variant_id' => $variant?->id, 'sku' => $owner->sku,
            'status' => $reasons ? 'excluded' : 'eligible', 'reasons' => array_values(array_unique($reasons)),
            'fingerprint' => $this->fingerprint($product, $variant), 'fields' => $fields];
    }

    public function xml(bool $recordExport = false): string
    {
        $records = $this->offers();
        $xml = new \XMLWriter;
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('rss');
        $xml->writeAttribute('version', '2.0');
        $xml->writeAttribute('xmlns:g', 'http://base.google.com/ns/1.0');
        $xml->startElement('channel');
        $xml->writeElement('title', setting('business.name', 'HB Technology Limited').' product feed');
        $xml->writeElement('link', url('/'));
        $xml->writeElement('description', 'Verified English product offers for Kenya in KES');
        foreach ($records->where('status', 'eligible') as $record) {
            $xml->startElement('item');
            foreach ($record['fields'] as $key => $value) {
                if ($value !== null && $value !== '') {
                    $xml->writeElement('g:'.$key, (string) $value);
                }
            }
            $xml->endElement();
            if ($recordExport) {
                DB::table($record['variant_id'] ? 'product_variants' : 'products')
                    ->where('id', $record['variant_id'] ?: $record['product_id'])
                    ->update(['merchant_feed_id' => $record['fields']['id'], 'merchant_first_exported_at' => DB::raw('COALESCE(merchant_first_exported_at, CURRENT_TIMESTAMP)')]);
            }
        }
        $xml->endElement();
        $xml->endElement();
        $xml->endDocument();

        return $xml->outputMemory();
    }
}
