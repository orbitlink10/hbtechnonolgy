@props(['product'])

@php
    $image = $product->primaryImage;
    $imageUrl = $product->imageUrl();
    $width = $image?->width ?: 600;
    $height = $image?->height ?: 600;
    $inStock = $product->isAvailable() || $product->allow_oversell;
    $badge = $product->isOnSale()
        ? ['Sale', 'bg-accent-300 text-brand-950']
        : (!$inStock ? ['Out of stock', 'bg-ink-800 text-white'] : null);
@endphp

<article class="hb-product-card">
    <a
        href="{{ route('products.show', $product->slug) }}"
        class="hb-product-media"
        data-analytics-item="{{ json_encode([
            'item_id' => $product->sku,
            'item_name' => $product->name,
            'item_brand' => $product->brand?->name,
            'item_category' => $product->primaryCategory?->name,
            'price' => ($product->effectivePriceMinor() ?? 0) / 100,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}"
        data-analytics-list="catalogue"
    >
        <img
            src="{{ $imageUrl }}"
            alt="{{ $image?->alt ?: $product->name }}"
            width="{{ $width }}"
            height="{{ $height }}"
            loading="lazy"
            decoding="async"
        >
        @if($badge)
            <span class="absolute left-3 top-3 rounded-full px-2.5 py-1 text-[11px] font-bold uppercase tracking-wide {{ $badge[1] }}">{{ $badge[0] }}</span>
        @endif
    </a>

    <div class="flex flex-1 flex-col border-t border-ink-100 p-3.5 sm:p-4">
        @if($product->brand)
            <a href="{{ route('brands.show', $product->brand->slug) }}" class="inline-flex min-h-6 items-center text-[10px] font-bold uppercase tracking-[0.14em] text-brand-700 hover:text-brand-900">{{ $product->brand->name }}</a>
        @endif
        <h3 class="mt-1 line-clamp-2 text-sm font-bold leading-5 text-ink-900">
            <a href="{{ route('products.show', $product->slug) }}" class="hover:text-brand-700">{{ $product->name }}</a>
        </h3>
        @if($product->model)
            <p class="mt-1 text-[11px] font-medium text-ink-500">Model {{ $product->model }}</p>
        @endif

        <div class="mt-auto pt-3">
            <x-price :product="$product" size="sm" />
            <p class="mt-1.5 flex items-center gap-1.5 text-[11px] font-semibold {{ $inStock ? 'text-emerald-700' : 'text-ink-500' }}">
                <span class="h-1.5 w-1.5 rounded-full {{ $inStock ? 'bg-emerald-600' : 'bg-ink-400' }}" aria-hidden="true"></span>
                {{ $product->stockLabel() }}
            </p>

            <div class="mt-3">
                @if($product->product_type === 'variant')
                    <a href="{{ route('products.show', $product->slug) }}" class="btn btn-primary w-full px-3 py-2 text-xs">Choose options</a>
                @elseif($product->isPurchasable())
                    <form method="post" action="{{ route('cart.add') }}">
                        @csrf
                        <input type="hidden" name="product_id" value="{{ $product->id }}">
                        <input type="hidden" name="quantity" value="1">
                        <button type="submit" class="btn btn-primary w-full px-3 py-2 text-xs" @disabled(!$inStock)>
                            {{ $inStock ? 'Add to cart' : 'Out of stock' }}
                        </button>
                    </form>
                @else
                    <a href="{{ route('quotes.create', ['product' => $product->id]) }}" class="btn btn-secondary w-full px-3 py-2 text-xs">Request quote</a>
                @endif
            </div>
        </div>
    </div>
</article>
