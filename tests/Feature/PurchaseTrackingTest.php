<?php

namespace Tests\Feature;

use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\Payments\PaymentManager;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Process\Process;
use Tests\Concerns\CreatesStoreData;
use Tests\TestCase;

class PurchaseTrackingTest extends TestCase
{
    use CreatesStoreData, RefreshDatabase;

    public function test_only_paid_order_sends_actual_value_once_after_consent(): void
    {
        config(['tajira.analytics.google_ads_id' => 'AW-123456', 'tajira.analytics.google_ads_purchase_label' => 'test-label']);
        Settings::set('seo.ga4_id', 'G-TEST123');
        Settings::set('analytics.require_consent', true);
        $this->enablePickup();
        $product = $this->product(['price_minor' => 123456]);
        $this->addToCart($product, 2);
        $order = app(CheckoutService::class)->placeOrder($this->checkoutData(), app(CartService::class)->payloadForCheckout(), null, 'tracking-test');
        $this->withSession(['order_access' => [$order->number => true]])
            ->get(route('orders.show', $order))->assertOk()->assertDontSee('var purchase =', false);
        app(PaymentManager::class)->manualConfirm($order, $this->admin(), 'Test payment', 'TRACKING-TEST');
        $response = $this->get(route('orders.show', $order))->assertOk();
        $process = new Process(['node', base_path('tests/Browser/purchase-tracking.cjs')], base_path());
        $process->setInput(json_encode(['html' => $response->getContent(), 'value' => 2469.12, 'transaction' => $order->number]));
        $process->run();
        $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
        $this->assertStringContainsString('verified', $process->getOutput());
    }

    public function test_ads_only_configuration_displays_consent_banner(): void
    {
        config(['tajira.analytics.google_ads_id' => 'AW-123456']);
        Settings::set('seo.ga4_id', '');
        Settings::set('analytics.require_consent', true);
        $this->get('/')->assertOk()->assertSee('Analytics consent')->assertSee('var adsId = "AW-123456";', false);
    }
}
