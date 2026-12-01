@extends('layouts.storefront')

@section('content')
    <div class="border-b border-ink-200 bg-white">
        <div class="container-page py-5 sm:py-7">
            <x-breadcrumbs :crumbs="$crumbs" />
            <div class="mt-4 grid gap-6 lg:grid-cols-[1fr_auto] lg:items-center">
                <div class="max-w-3xl">
                    <p class="text-xs font-bold uppercase tracking-[0.16em] text-brand-700">HB Technology catalogue</p>
                    <h1 class="mt-2 text-3xl font-extrabold tracking-tight text-ink-900 sm:text-4xl">{{ $category->name }}</h1>
                    @if($category->description)
                        <p class="mt-3 text-sm leading-6 text-ink-600">{{ $category->description }}</p>
                    @endif
                    <div class="mt-4 flex flex-wrap items-center gap-3 text-sm">
                        <span class="font-semibold text-ink-800">{{ number_format($products->total()) }} product{{ $products->total() === 1 ? '' : 's' }}</span>
                        <span class="text-ink-300" aria-hidden="true">|</span>
                        <a href="{{ route('quotes.create') }}" class="font-bold text-brand-700 hover:text-brand-900">Need a project quote? &rarr;</a>
                    </div>
                </div>
                @if($category->image_path)
                    <div class="hidden h-32 w-32 items-center justify-center overflow-hidden rounded-2xl border border-ink-200 bg-ink-50 p-3 lg:flex">
                        <img src="{{ asset('storage/'.$category->image_path) }}" alt="" width="381" height="381" loading="lazy" decoding="async" class="h-full w-full object-contain">
                    </div>
                @endif
            </div>

            @if($category->activeChildren->isNotEmpty())
                <div class="mt-5 flex flex-wrap gap-2">
                    <a href="{{ route('categories.show', $category->slug) }}" class="rounded-full border border-brand-200 bg-brand-50 px-3 py-1.5 text-sm font-bold text-brand-900">All {{ $category->name }}</a>
                    @foreach($category->activeChildren as $child)
                        <a href="{{ route('categories.show', $child->slug) }}" class="rounded-full border border-ink-200 bg-white px-3 py-1.5 text-sm font-semibold text-ink-700 hover:border-brand-300 hover:bg-brand-50 hover:text-brand-900">
                            {{ $child->name }} <span class="text-xs font-normal text-ink-500">({{ $child->published_products_count }})</span>
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    <div class="container-page py-7">
        <div class="lg:grid lg:grid-cols-[260px_1fr] lg:gap-7">
            <aside class="hidden lg:block">
                <div class="card hb-sticky-card p-4">
                    <div class="mb-4 flex items-center justify-between">
                        <h2 class="text-sm font-bold text-ink-900">Filter products</h2>
                        <a href="{{ route('categories.show', $category->slug) }}" class="text-xs font-semibold text-brand-700 hover:text-brand-900">Reset</a>
                    </div>
                    @include('storefront.products.partials.filters', ['filters' => $filters, 'filterGroups' => $filterGroups, 'filterBrands' => $filterBrands, 'prefix' => 'desktop'])
                </div>
            </aside>

            <div class="min-w-0">
                <details class="card mb-4 p-4 lg:hidden">
                    <summary class="cursor-pointer text-sm font-bold text-ink-900">Filters and sorting</summary>
                    <div class="mt-4">
                        @include('storefront.products.partials.filters', ['filters' => $filters, 'filterGroups' => $filterGroups, 'filterBrands' => $filterBrands, 'prefix' => 'mobile'])
                    </div>
                </details>

                <h2 class="sr-only">Products in {{ $category->name }}</h2>
                <div class="mb-4 flex flex-wrap items-center justify-between gap-2 text-sm text-ink-600">
                    <p>
                        @if($products->total() > 0)
                            Showing <strong class="font-semibold text-ink-800">{{ number_format($products->firstItem()) }}&ndash;{{ number_format($products->lastItem()) }}</strong>
                            of <strong class="font-semibold text-ink-800">{{ number_format($products->total()) }}</strong>
                        @else
                            No products matched
                        @endif
                    </p>
                    <p class="text-xs">Prices in KES, inclusive of VAT where shown.</p>
                </div>

                @include('storefront.products.partials.grid', ['products' => $products])
            </div>
        </div>

        @if($category->buying_advice)
            <section class="mt-12 max-w-4xl" aria-labelledby="buying-advice-heading">
                <h2 id="buying-advice-heading" class="text-xl font-extrabold text-ink-900">Buying advice</h2>
                <div class="prose-content mt-3">{!! $category->buying_advice !!}</div>
            </section>
        @endif
    </div>
@endsection
