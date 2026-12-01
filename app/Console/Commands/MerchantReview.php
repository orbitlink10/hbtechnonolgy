<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Services\MerchantFeedService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class MerchantReview extends Command
{
    protected $signature = 'merchant:review {file : JSON array of evidence-backed offer reviews}';

    protected $description = 'Apply explicit catalogue-owner reviews; never infer prices or manufacturer identifiers';

    public function handle(MerchantFeedService $feed): int
    {
        $rows = json_decode(file_get_contents($this->argument('file')), true, 512, JSON_THROW_ON_ERROR);
        Validator::make(['rows' => $rows], ['rows' => 'required|array|list', 'rows.*.product_id' => 'required|integer',
            'rows.*.variant_id' => 'nullable|integer', 'rows.*.fingerprint' => 'required|string|size:64',
            'rows.*.title' => 'required|string|max:150', 'rows.*.reviewer' => 'required|string|max:180',
            'rows.*.manufacturer_url' => 'required|url:https', 'rows.*.condition' => 'required|in:new,used,refurbished',
            'rows.*.identifiers_absent' => 'required|boolean', 'rows.*.physical' => 'required|boolean',
            'rows.*.shippable' => 'required|boolean', 'rows.*.actual_price_verified' => 'required|boolean',
            'rows.*.image_verified' => 'required|boolean', 'rows.*.online_purchase_verified' => 'required|boolean',
            'rows.*.google_product_category' => 'nullable|string|max:750',
        ])->validate();
        DB::transaction(function () use ($rows, $feed) {
            foreach ($rows as $row) {
                $product = Product::findOrFail($row['product_id']);
                $variant = empty($row['variant_id']) ? null : $product->variants()->findOrFail($row['variant_id']);
                if (! hash_equals($feed->fingerprint($product, $variant), $row['fingerprint'])) {
                    throw new \RuntimeException('Catalogue changed; repeat review for product '.$product->id);
                }
                unset($row['product_id'], $row['variant_id']);
                $row['reviewed_at'] = now()->toIso8601String();
                ($variant ?? $product)->update(['merchant_review' => $row]);
            }
        });
        $this->info(count($rows).' reviews stored. Run merchant:audit to check eligibility.');

        return self::SUCCESS;
    }
}
