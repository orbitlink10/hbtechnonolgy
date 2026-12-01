@props(['product', 'variant' => null, 'size' => 'base'])

@php
    $price = $product->effectivePriceMinor($variant);
    $list = $variant?->price_minor ?? $product->price_minor;
    $onSale = $variant && $variant->sale_price_minor !== null
        ? $variant->sale_price_minor < ($variant->price_minor ?? PHP_INT_MAX)
        : $product->isOnSale();
    $inclusive = $product->taxInclusive();
    $rate = (float) setting('tax.rate_percent', config('tajira.tax.rate_percent', 16));
    $exTax = $price !== null && $inclusive && $rate > 0
        ? (int) round($price * 10000 / (10000 + $rate * 100))
        : null;
    $mainSize = match ($size) {
        'lg' => 'text-3xl',
        'sm' => 'text-base',
        default => 'text-xl',
    };
    $noteSize = $size === 'lg' ? 'text-sm' : 'text-[11px]';
@endphp

@if($price === null)
    <div>
        <p class="text-base font-extrabold text-brand-900">Request price</p>
        <p class="mt-0.5 text-[11px] text-ink-500">Priced by quotation for this item.</p>
    </div>
@else
    <div>
        <div class="flex flex-wrap items-baseline gap-2">
            <span class="hb-price {{ $mainSize }}">{{ money($price) }}</span>
            @if($onSale && $list)
                <span class="text-xs text-ink-400 line-through">{{ money($list) }}</span>
            @endif
        </div>
        <p class="mt-0.5 {{ $noteSize }} text-ink-500">
            {{ $inclusive ? 'Inclusive of VAT' : 'VAT added at checkout' }}
        </p>
        @if($size === 'lg' && $exTax)
            <p class="mt-1 text-sm text-ink-600">KES {{ number_format($exTax / 100) }} before VAT</p>
        @endif
    </div>
@endif
