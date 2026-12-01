@extends('layouts.storefront')

@section('content')
    <div class="border-b border-ink-200 bg-white">
        <div class="container-page py-6">
            <x-breadcrumbs :crumbs="[['name' => 'Home', 'url' => '/'], ['name' => 'Search', 'url' => route('search')]]" />
            <div class="mt-4 max-w-3xl">
                <p class="text-xs font-bold uppercase tracking-[0.16em] text-brand-700">Search the HB Technology catalogue</p>
                <h1 class="mt-2 text-3xl font-extrabold tracking-tight text-ink-900">
                    @if($filters['q'] !== '')
                        Results for &ldquo;{{ $filters['q'] }}&rdquo;
                    @else
                        Search products
                    @endif
                </h1>
                <p class="mt-2 text-sm text-ink-600">Search by product name, brand, model number or SKU. Exact model and SKU matches are prioritised.</p>
            </div>

            <form method="get" action="{{ route('search') }}" class="mt-5 flex max-w-2xl gap-2" role="search">
                <label for="search-page-input" class="sr-only">Search products</label>
                <input id="search-page-input" type="search" name="q" value="{{ $filters['q'] }}" class="field-input" placeholder="Laptop model, printer, brand or SKU">
                <button class="btn btn-primary shrink-0" type="submit">Search</button>
            </form>
        </div>
    </div>

    <div class="container-page py-7">
        <div class="lg:grid lg:grid-cols-[260px_1fr] lg:gap-7">
            <aside class="hidden lg:block">
                <div class="card hb-sticky-card p-4">
                    <div class="mb-4 flex items-center justify-between">
                        <h2 class="text-sm font-bold text-ink-900">Filter results</h2>
                        <a href="{{ route('search', ['q' => $filters['q']]) }}" class="text-xs font-semibold text-brand-700 hover:text-brand-900">Reset</a>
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

                <h2 class="sr-only">Search results</h2>
                <div class="mb-4 flex flex-wrap items-center justify-between gap-2 text-sm text-ink-600">
                    <p>{{ number_format($products->total()) }} result{{ $products->total() === 1 ? '' : 's' }}{{ $filters['q'] !== '' ? ' for &ldquo;'.$filters['q'].'&rdquo;' : '' }}</p>
                    @if($filters['q'] !== '')
                        <a href="{{ route('products.index') }}" class="text-xs font-bold text-brand-700 hover:text-brand-900">Browse all products &rarr;</a>
                    @endif
                </div>

                @include('storefront.products.partials.grid', ['products' => $products, 'emptyMessage' => 'No products matched this search.'])
            </div>
        </div>
    </div>
@endsection
