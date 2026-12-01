@extends('layouts.storefront')

@section('content')
    <div class="border-b border-ink-200 bg-white">
        <div class="container-page py-6">
            <x-breadcrumbs :crumbs="[['name' => 'Home', 'url' => '/'], ['name' => 'Shop all', 'url' => route('products.index')]]" />
            <div class="mt-4 flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                <div class="max-w-3xl">
                    <p class="text-xs font-bold uppercase tracking-[0.16em] text-brand-700">HB Technology catalogue</p>
                    <h1 class="mt-2 text-3xl font-extrabold tracking-tight text-ink-900 sm:text-4xl">Shop all products</h1>
                    <p class="mt-3 text-sm leading-6 text-ink-600">
                        Genuine laptops, desktops, printers, UPS units, monitors, networking and accessories available from HB Technology in Nairobi. Compare models and prices in Kenya, then order online or request a quotation.
                    </p>
                </div>
                <div class="flex shrink-0 flex-wrap gap-2">
                    <a href="{{ route('quotes.create') }}" class="btn btn-secondary">Request a quote</a>
                    <a href="{{ route('contact') }}" class="btn btn-primary">Contact us</a>
                </div>
            </div>

            <div class="mt-5 flex gap-2 overflow-x-auto pb-1">
                @foreach($shopCategories as $category)
                    <a href="{{ route('categories.show', $category->slug) }}" class="shrink-0 rounded-full border border-ink-200 bg-white px-3.5 py-1.5 text-sm font-semibold text-ink-700 hover:border-brand-300 hover:bg-brand-50 hover:text-brand-900">
                        {{ $category->name }}
                    </a>
                @endforeach
            </div>
        </div>
    </div>

    <div class="container-page py-7">
        <div class="lg:grid lg:grid-cols-[260px_1fr] lg:gap-7">
            <aside class="hidden lg:block">
                <div class="card hb-sticky-card p-4">
                    <div class="mb-4 flex items-center justify-between">
                        <h2 class="text-sm font-bold text-ink-900">Filters</h2>
                        <a href="{{ route('products.index') }}" class="text-xs font-semibold text-brand-700 hover:text-brand-900">Reset</a>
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

                <h2 class="sr-only">All products</h2>
                <div class="mb-4 flex flex-wrap items-center justify-between gap-2 text-sm text-ink-600">
                    <p>
                        @if($products->total() > 0)
                            Showing <strong class="font-semibold text-ink-800">{{ number_format($products->firstItem()) }}&ndash;{{ number_format($products->lastItem()) }}</strong>
                            of <strong class="font-semibold text-ink-800">{{ number_format($products->total()) }}</strong> products
                        @else
                            No products matched
                        @endif
                    </p>
                    <p class="text-xs">Prices in KES, inclusive of VAT where shown.</p>
                </div>

                @include('storefront.products.partials.grid', ['products' => $products])
            </div>
        </div>
    </div>
@endsection
