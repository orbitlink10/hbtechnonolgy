<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\MerchantFeedService;
use App\Services\StructuredDataService;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\Concerns\CreatesStoreData;
use Tests\TestCase;

class MerchantFeedTest extends TestCase
{
    use CreatesStoreData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        URL::forceRootUrl('https://tajira.test');
        URL::forceScheme('https');
        config(['tajira.feeds.merchant_enabled' => true, 'tajira.feeds.checkout_verified' => true]);
    }

    private function reviewed(array $overrides = []): Product
    {
        $product = $this->product(array_merge(['model' => 'SG108', 'mpn' => 'SG108', 'tax_inclusive' => true,
            'short_description' => 'Eight port gigabit switch & desktop enclosure.', 'description' => 'Eight port gigabit switch & desktop enclosure.',
        ], $overrides));
        $product->images()->create(['path' => 'products/switch.jpg', 'alt' => 'Exact switch', 'width' => 800, 'height' => 800, 'is_primary' => true]);
        $product = $product->fresh();
        $product->update(['merchant_review' => $this->reviewFor($product)]);

        return $product->fresh();
    }

    private function reviewFor(Product $product, ?ProductVariant $variant = null): array
    {
        return ['fingerprint' => app(MerchantFeedService::class)->fingerprint($product, $variant),
            'title' => 'Test Brand SG108 8-Port Gigabit Desktop Switch', 'condition' => 'new',
            'reviewer' => 'Test reviewer', 'manufacturer_url' => 'https://manufacturer.test/sg108',
            'physical' => true, 'shippable' => true, 'actual_price_verified' => true, 'image_verified' => true,
            'online_purchase_verified' => true, 'identifiers_absent' => false];
    }

    public function test_feed_page_schema_cart_checkout_prices_match_and_xml_is_valid(): void
    {
        $product = $this->reviewed(['price_minor' => 123456]);
        $feed = $this->get(route('feeds.merchant'))->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $xml = simplexml_load_string($feed->getContent());
        $this->assertNotFalse($xml);
        $fields = $xml->channel->item->children('http://base.google.com/ns/1.0');
        $this->assertSame('1234.56 KES', (string) $fields->price);
        $this->assertSame($product->sku, (string) $fields->id);
        $this->assertSame('in_stock', (string) $fields->availability);
        $this->get(route('products.show', $product))->assertOk()->assertSee('KES 1,234.56');
        $this->assertSame('1234.56', app(StructuredDataService::class)->product($product)['offers']['price']);
        $this->enablePickup();
        $this->addToCart($product);
        $this->assertSame(123456, app(CartService::class)->items()->first()['unit_price_minor']);
        $order = app(CheckoutService::class)->placeOrder($this->checkoutData(), app(CartService::class)->payloadForCheckout(), null, 'merchant-test');
        $this->assertSame(123456, $order->total_minor);
        $this->assertSame('KES', $order->currency);
    }

    public function test_sold_out_exported_offer_keeps_id_but_quote_only_is_removed_immediately(): void
    {
        $product = $this->reviewed();
        $this->get(route('feeds.merchant'))->assertSee($product->sku);
        $product->refresh()->update(['stock_quantity' => 0]);
        $this->get(route('feeds.merchant'))->assertSee($product->sku)->assertSee('out_of_stock');
        $product->update(['price_on_request' => true]);
        $this->get(route('feeds.merchant'))->assertDontSee('<item>', false);
        $this->assertContains('quote_only', app(MerchantFeedService::class)->assess($product->fresh())['reasons']);
    }

    public function test_unreviewed_initially_sold_out_and_unpublished_products_are_excluded(): void
    {
        $unreviewed = $this->product();
        $soldOut = $this->reviewed(['stock_quantity' => 0]);
        $draft = $this->reviewed(['status' => 'draft']);
        $service = app(MerchantFeedService::class);
        $this->assertContains('manufacturer_and_catalogue_review_pending', $service->assess($unreviewed)['reasons']);
        $this->assertContains('initial_launch_out_of_stock', $service->assess($soldOut)['reasons']);
        $this->assertContains('unpublished', $service->assess($draft)['reasons']);
        $this->get(route('feeds.merchant'))->assertDontSee('<item>', false);
    }

    public function test_gtin_requires_digits_valid_length_and_checksum_and_no_is_not_inferred(): void
    {
        $this->assertTrue(MerchantFeedService::validGtin('4006381333931'));
        $this->assertFalse(MerchantFeedService::validGtin('4006381333932'));
        $this->assertFalse(MerchantFeedService::validGtin('ABCDEFGHIJKLM'));
        $product = $this->reviewed(['mpn' => null, 'gtin' => null]);
        $this->assertContains('manufacturer_identifiers_unverified', app(MerchantFeedService::class)->assess($product)['reasons']);
        $this->get(route('feeds.merchant'))->assertDontSee('<g:identifier_exists>no', false);
    }

    public function test_price_change_requires_new_review_and_sale_transition_is_live(): void
    {
        $product = $this->reviewed(['sale_price_minor' => 90000, 'sale_starts_at' => now()->addDay()]);
        $this->get(route('feeds.merchant'))->assertSee('1000.00 KES');
        $this->travel(2)->days();
        $this->get(route('feeds.merchant'))->assertSee('900.00 KES');
        $product->update(['price_minor' => 200000]);
        $this->get(route('feeds.merchant'))->assertDontSee('<item>', false);
    }

    public function test_variant_offer_opens_selected_variant_and_matches_cart_and_schema(): void
    {
        $product = $this->reviewed(['product_type' => 'variant']);
        $variant = $product->variants()->create(['sku' => 'SWITCH-BLACK', 'name' => 'Black', 'mpn' => 'SG108-B',
            'attributes' => ['color' => 'Black'], 'price_minor' => 140000, 'stock_quantity' => 4, 'is_active' => true]);
        $variant->update(['merchant_review' => $this->reviewFor($product, $variant)]);
        $this->get(route('feeds.merchant'))->assertSee('1400.00 KES')->assertSee('item_group_id')->assertSee('?variant='.$variant->id);
        $this->get(route('products.show', $product).'?variant='.$variant->id)->assertOk()
            ->assertSee('KES 1,400')->assertSee('SWITCH-BLACK')->assertSee('value="'.$variant->id.'" selected', false);
        $this->get(route('products.show', $product).'?variant=999999')->assertNotFound();
        $this->assertSame('1400.00', app(StructuredDataService::class)->variant($product, $variant)['offers']['price']);
        app(CartService::class)->add($product, 1, $variant->id);
        $this->assertSame(140000, app(CartService::class)->items()->first()['unit_price_minor']);
        $product->update(['price_on_request' => true]);
        $this->assertNull($product->effectivePriceMinor($variant));
        $this->assertNull($variant->fresh()->effectivePriceMinor());
    }

    public function test_disabled_and_token_protected_feeds_and_checkout_gate(): void
    {
        config(['tajira.feeds.merchant_enabled' => false]);
        $this->get(route('feeds.merchant'))->assertNotFound();
        config(['tajira.feeds.merchant_enabled' => true, 'tajira.feeds.merchant_token' => 'secret']);
        Settings::flush();
        $this->get(route('feeds.merchant'))->assertForbidden();
        $this->reviewed();
        config(['tajira.feeds.checkout_verified' => false]);
        $this->get(route('feeds.merchant', ['token' => 'secret']))->assertOk()->assertDontSee('<item>', false);
    }

    public function test_audit_is_read_only_and_review_command_rejects_stale_data(): void
    {
        $product = $this->reviewed();
        $this->artisan('merchant:audit')->assertSuccessful();
        $this->assertNull($product->fresh()->merchant_first_exported_at);
        $file = tempnam(sys_get_temp_dir(), 'merchant-review');
        try {
            file_put_contents($file, json_encode([array_merge($product->merchant_review, ['product_id' => $product->id])]));
            $this->artisan('merchant:review', ['file' => $file])->assertSuccessful();
            $product->update(['name' => 'Changed identity']);
            $this->expectException(\RuntimeException::class);
            $this->artisan('merchant:review', ['file' => $file])->run();
        } finally {
            unlink($file);
        }
    }

    public function test_conflicting_copy_and_duplicate_offer_ids_are_reported_and_excluded(): void
    {
        $first = $this->reviewed();
        $second = $this->reviewed(['merchant_feed_id' => $first->sku]);
        $offers = app(MerchantFeedService::class)->offers();
        $this->assertCount(2, $offers->where('status', 'excluded'));
        $this->assertContains('duplicate_feed_id', $offers->first()['reasons']);
        $this->get(route('feeds.merchant'))->assertDontSee('<item>', false);
        $second->update(['description' => 'Quotation-only product; contact us to purchase.']);
        $this->assertContains('conflicting_purchase_description', app(MerchantFeedService::class)->assess($second->fresh())['reasons']);
    }

    public function test_long_sku_gets_short_stable_offer_id_which_survives_sku_change(): void
    {
        $product = $this->reviewed(['sku' => str_repeat('A', 70)]);
        $id = 'product-'.$product->id;
        $this->get(route('feeds.merchant'))->assertSee('<g:id>'.$id.'</g:id>', false);
        $product->refresh()->update(['sku' => 'NEW-INTERNAL-SKU']);
        $product->update(['merchant_review' => $this->reviewFor($product->fresh())]);
        $this->get(route('feeds.merchant'))->assertSee('<g:id>'.$id.'</g:id>', false);
        $this->assertSame($id, $product->fresh()->merchant_feed_id);
    }
}
