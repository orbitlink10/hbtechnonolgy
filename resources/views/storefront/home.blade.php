@extends('layouts.storefront')

@section('content')
    @php
        $till = config('hb.business.mpesa_till');
        $categoryIcons = [
            'projectors' => '<path stroke-linecap="round" stroke-linejoin="round" d="M3.75 5.25h16.5v10.5H3.75zM7.5 19.5h9M12 15.75v3.75M16.5 9.75h.008v.008H16.5z"/>',
            'monitors' => '<path stroke-linecap="round" stroke-linejoin="round" d="M3.75 4.5h16.5v11.25H3.75zM8.25 19.5h7.5M12 15.75v3.75"/>',
        ];
    @endphp

    @push('head')
        <link rel="preload" as="image" href="{{ asset('images/hb-hero-800.webp') }}" media="(max-width: 767px)" type="image/webp" fetchpriority="high">
        <link rel="preload" as="image" href="{{ asset('images/hb-hero.webp') }}" media="(min-width: 768px)" type="image/webp" fetchpriority="high">
    @endpush

    <section class="hb-hero" aria-labelledby="home-heading">
        <img
            src="{{ asset('images/hb-hero-800.webp') }}"
            srcset="{{ asset('images/hb-hero-800.webp') }} 800w, {{ asset('images/hb-hero.webp') }} 1200w"
            sizes="100vw"
            alt="Laptops available at HB Technology"
            width="1200"
            height="630"
            class="hb-hero-media"
            fetchpriority="high"
            decoding="async"
        >
        <div class="hb-hero-overlay" aria-hidden="true"></div>
        <div class="container-page">
            <div class="hb-hero-copy">
                <span class="hb-eyebrow">{{ setting('business.name', 'HB Technology Limited') }} &middot; Nairobi</span>
                <h1 id="home-heading" class="mt-5">Genuine tech for work, study and business.</h1>
                <p class="mt-4 max-w-xl">
                    Laptops, desktops, printers, UPS units, monitors, networking and accessories from trusted brands. Compare models in Kenyan shillings and confirm availability with our team.
                </p>
                <div class="mt-6 flex flex-wrap gap-3">
                    <a href="{{ route('categories.show', 'laptops') }}" class="btn btn-accent px-5 py-3">Shop laptops</a>
                    <a href="{{ route('products.index') }}" class="btn border border-white/25 bg-white/10 px-5 py-3 text-white hover:bg-white/20">Browse all products</a>
                    <a href="{{ route('quotes.create') }}" class="btn border border-transparent px-3 py-3 text-brand-100 hover:text-white">Need a quote? &rarr;</a>
                </div>
                <div class="mt-7 flex flex-wrap gap-x-5 gap-y-2 text-xs font-semibold text-brand-100/90">
                    <span class="inline-flex items-center gap-2"><span class="h-1.5 w-1.5 rounded-full bg-accent-300" aria-hidden="true"></span>Genuine products</span>
                    @if($till)
                        <span class="inline-flex items-center gap-2"><span class="h-1.5 w-1.5 rounded-full bg-accent-300" aria-hidden="true"></span>M-PESA Till {{ $till }}</span>
                    @endif
                    <span class="inline-flex items-center gap-2"><span class="h-1.5 w-1.5 rounded-full bg-accent-300" aria-hidden="true"></span>Nairobi pickup</span>
                    <span class="inline-flex items-center gap-2"><span class="h-1.5 w-1.5 rounded-full bg-accent-300" aria-hidden="true"></span>Nationwide delivery</span>
                </div>
            </div>
        </div>
    </section>

    <section class="container-page py-10 sm:py-14" aria-labelledby="categories-heading">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.16em] text-brand-700">Browse the catalogue</p>
                <h2 id="categories-heading" class="hb-section-title mt-1">Shop by category</h2>
            </div>
            <a href="{{ route('products.index') }}" class="text-sm font-bold text-brand-700 hover:text-brand-900">All products &rarr;</a>
        </div>

        <div class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
            @foreach($categories as $category)
                <a href="{{ route('categories.show', $category->slug) }}" class="hb-category-card">
                    <span class="hb-category-media">
                        @if($category->image_path)
                            <img src="{{ asset('storage/'.$category->image_path) }}" alt="" width="381" height="381" loading="lazy" decoding="async">
                        @else
                            <span class="hb-category-icon">
                                <svg class="h-10 w-10" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                    {!! $categoryIcons[$category->slug] ?? '<path stroke-linecap="round" stroke-linejoin="round" d="M4.5 7.5h15M4.5 12h15M4.5 16.5h9"/>' !!}
                                </svg>
                            </span>
                        @endif
                    </span>
                    <span class="mt-3 block">
                        <span class="block text-sm font-bold leading-5 text-ink-900">{{ $category->name }}</span>
                        <span class="mt-0.5 block text-xs font-medium text-ink-500">{{ number_format($category->published_products_count) }} products</span>
                    </span>
                </a>
            @endforeach
        </div>
    </section>

    <section class="border-y border-ink-200 bg-white py-10 sm:py-14" aria-labelledby="featured-heading">
        <div class="container-page">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <p class="text-xs font-bold uppercase tracking-[0.16em] text-brand-700">Available from stock</p>
                    <h2 id="featured-heading" class="hb-section-title mt-1">Latest arrivals</h2>
                    <p class="mt-2 text-sm text-ink-600">Prices are shown in KES and include VAT where applicable. Availability is confirmed with your order.</p>
                </div>
                <a href="{{ route('products.index') }}" class="text-sm font-bold text-brand-700 hover:text-brand-900">Shop all products &rarr;</a>
            </div>

            @if($featured->isEmpty())
                <div class="mt-6 rounded-xl border border-dashed border-ink-300 bg-ink-50 p-10 text-center">
                    <p class="font-semibold text-ink-800">Products are being prepared.</p>
                    <p class="mt-1 text-sm text-ink-600">Published products will appear here. Contact us for current availability.</p>
                    <a href="{{ route('contact') }}" class="btn btn-primary mt-4">Contact HB Technology</a>
                </div>
            @else
                <div class="mt-6 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
                    @foreach($featured as $product)
                        <x-product-card :product="$product" />
                    @endforeach
                </div>
            @endif
        </div>
    </section>

    @if($brands->isNotEmpty())
        <section class="container-page py-10 sm:py-14" aria-labelledby="brands-heading">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <p class="text-xs font-bold uppercase tracking-[0.16em] text-brand-700">Trusted names</p>
                    <h2 id="brands-heading" class="hb-section-title mt-1">Shop by brand</h2>
                </div>
                <a href="{{ route('brands.index') }}" class="text-sm font-bold text-brand-700 hover:text-brand-900">All brands &rarr;</a>
            </div>
            <div class="mt-5 grid grid-cols-3 gap-2 sm:grid-cols-4 lg:grid-cols-6">
                @foreach($brands as $brand)
                    <a href="{{ route('brands.show', $brand->slug) }}" class="hb-brand-tile" title="{{ $brand->name }}">
                        <img src="{{ asset('storage/'.$brand->logo_path) }}" alt="{{ $brand->name }}" width="160" height="70" loading="lazy" decoding="async">
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    <section class="border-y border-ink-200 bg-white py-10 sm:py-14" aria-labelledby="why-heading">
        <div class="container-page">
            <div class="max-w-2xl">
                <p class="text-xs font-bold uppercase tracking-[0.16em] text-brand-700">Why HB Technology</p>
                <h2 id="why-heading" class="hb-section-title mt-1">A local technology partner, not just a checkout.</h2>
                <p class="mt-2 text-sm leading-6 text-ink-600">We help you confirm the exact model, specification and availability before you spend. Visit our shop in Nairobi or talk to us by phone, email or WhatsApp.</p>
            </div>
            <div class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div class="hb-trust-card">
                    <span class="hb-trust-icon">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>
                    </span>
                    <div>
                        <h3 class="text-sm font-bold text-ink-900">Genuine products</h3>
                        <p class="mt-1 text-xs leading-5 text-ink-600">Products sourced from established brands, with manufacturer warranty support where applicable.</p>
                    </div>
                </div>
                <div class="hb-trust-card">
                    <span class="hb-trust-icon">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 0 0 6 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 0 1 6 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 0 1 6-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0 0 18 18a8.967 8.967 0 0 0-6 2.292m0-14.25v14.25"/></svg>
                    </span>
                    <div>
                        <h3 class="text-sm font-bold text-ink-900">Practical advice</h3>
                        <p class="mt-1 text-xs leading-5 text-ink-600">Tell us the workload, software or project. We help match the specification to the job.</p>
                    </div>
                </div>
                <div class="hb-trust-card">
                    <span class="hb-trust-icon">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 0 0 2.25-2.25V6.75A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25v10.5A2.25 2.25 0 0 0 4.5 19.5Z"/></svg>
                    </span>
                    <div>
                        <h3 class="text-sm font-bold text-ink-900">M-PESA &amp; local payment</h3>
                        <p class="mt-1 text-xs leading-5 text-ink-600">Pay through MPESA Till {{ $till }} after confirming the amount with our team, or use an available checkout option.</p>
                    </div>
                </div>
                <div class="hb-trust-card">
                    <span class="hb-trust-icon">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 18.75a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 0 1-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h1.125c.621 0 1.129-.504 1.09-1.124a17.902 17.902 0 0 0-3.213-9.193 2.056 2.056 0 0 0-1.58-.86H14.25M16.5 18.75h-2.25m0-11.177v-.958c0-.568-.422-1.048-.987-1.106a48.554 48.554 0 0 0-10.026 0 1.106 1.106 0 0 0-.987 1.106v7.635m12-6.677v6.677m0 4.5v-4.5m0 0h-12"/></svg>
                    </span>
                    <div>
                        <h3 class="text-sm font-bold text-ink-900">Nairobi pickup &amp; delivery</h3>
                        <p class="mt-1 text-xs leading-5 text-ink-600">Collect from Jamia Mall on Tubman Road, or confirm delivery to your county with our team.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    @if($guides->isNotEmpty())
        <section class="container-page py-10 sm:py-14" aria-labelledby="guides-heading">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <p class="text-xs font-bold uppercase tracking-[0.16em] text-brand-700">Buy with confidence</p>
                    <h2 id="guides-heading" class="hb-section-title mt-1">Buying guides</h2>
                </div>
                <a href="{{ route('guides.index') }}" class="text-sm font-bold text-brand-700 hover:text-brand-900">All guides &rarr;</a>
            </div>
            <div class="mt-5 grid gap-4 md:grid-cols-3">
                @foreach($guides as $guide)
                    <article class="card flex flex-col p-5">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-brand-700">{{ $guide->category?->name ?: 'Guide' }}</p>
                        <h3 class="mt-2 text-base font-bold leading-6 text-ink-900">
                            <a href="{{ route('guides.show', $guide->slug) }}" class="hover:text-brand-700">{{ $guide->title }}</a>
                        </h3>
                        <p class="mt-2 line-clamp-3 text-sm leading-6 text-ink-600">{{ $guide->excerpt }}</p>
                        <a href="{{ route('guides.show', $guide->slug) }}" class="mt-4 text-sm font-bold text-brand-700 hover:text-brand-900">Read guide &rarr;</a>
                    </article>
                @endforeach
            </div>
        </section>
    @endif

    <section class="container-page pb-14">
        <div class="hb-quote-band px-6 py-9 sm:px-10">
            <div class="flex flex-col gap-6 md:flex-row md:items-center md:justify-between">
                <div class="max-w-2xl">
                    <p class="text-xs font-bold uppercase tracking-[0.16em] text-accent-300">For offices, schools and projects</p>
                    <h2 class="mt-2 text-2xl font-extrabold tracking-tight text-white sm:text-3xl">Need a formal quotation?</h2>
                    <p class="mt-2 text-sm leading-6 text-brand-100/85">Send the models, quantities and delivery county. Our team will confirm price, availability, warranty and delivery terms before you commit.</p>
                </div>
                <div class="flex shrink-0 flex-wrap gap-3">
                    <a href="{{ route('quotes.create') }}" class="btn btn-accent">Request a quotation</a>
                    @if(setting('business.phone'))
                        <a href="{{ tel_url() }}" class="btn border border-white/25 bg-white/10 text-white hover:bg-white/20">Call {{ setting('business.phone') }}</a>
                    @endif
                </div>
            </div>
        </div>
    </section>
@endsection
