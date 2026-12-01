@extends('layouts.storefront')

@section('content')
    <div class="border-b border-ink-200 bg-white">
        <div class="container-page py-6">
            <x-breadcrumbs :crumbs="$crumbs" />
            <div class="mt-4 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-center gap-4">
                    @if($brand->logo_path)
                        <span class="flex h-16 w-24 shrink-0 items-center justify-center rounded-xl border border-ink-200 bg-white p-2">
                            <img src="{{ asset('storage/'.$brand->logo_path) }}" alt="{{ $brand->name }}" width="160" height="70" class="max-h-12 w-full object-contain">
                        </span>
                    @else
                        <span class="flex h-16 w-16 items-center justify-center rounded-xl bg-brand-900 text-xl font-extrabold text-white">{{ strtoupper(substr($brand->name, 0, 2)) }}</span>
                    @endif
                    <div>
                        <h1 class="text-3xl font-extrabold tracking-tight text-ink-900 sm:text-4xl">{{ $brand->name }} products in Kenya</h1>
                        <p class="mt-1 text-sm text-ink-500">{{ number_format($products->total()) }} product{{ $products->total() === 1 ? '' : 's' }} available from HB Technology</p>
                    </div>
                </div>
                <a href="{{ route('quotes.create') }}" class="btn btn-primary w-fit">Request a quote</a>
            </div>
            @if($brand->description)
                <div class="mt-4 max-w-3xl text-sm leading-6 text-ink-600">{{ $brand->description }}</div>
            @endif
        </div>
    </div>

    <div class="container-page py-7">
        @if($categories->isNotEmpty())
            <div class="mb-5 flex flex-wrap gap-2">
                @foreach($categories as $category)
                    <a href="{{ route('categories.show', $category->slug) }}?brand[]={{ $brand->slug }}" class="rounded-full border border-ink-200 bg-white px-3 py-1.5 text-sm font-semibold text-ink-700 hover:border-brand-300 hover:text-brand-800">
                        {{ $category->name }} <span class="text-xs font-normal text-ink-500">({{ $category->published_products_count }})</span>
                    </a>
                @endforeach
            </div>
        @endif

        <div class="lg:grid lg:grid-cols-[260px_1fr] lg:gap-7">
            <aside class="hidden lg:block">
                <div class="card hb-sticky-card p-4">
                    <div class="mb-4 flex items-center justify-between">
                        <h2 class="text-sm font-bold text-ink-900">Filter {{ $brand->name }}</h2>
                        <a href="{{ route('brands.show', $brand->slug) }}" class="text-xs font-semibold text-brand-700 hover:text-brand-900">Reset</a>
                    </div>
                    @include('storefront.products.partials.filters', ['filters' => $filters, 'filterGroups' => $filterGroups, 'filterBrands' => collect(), 'prefix' => 'desktop'])
                </div>
            </aside>

            <div class="min-w-0">
                <details class="card mb-4 p-4 lg:hidden">
                    <summary class="cursor-pointer text-sm font-bold text-ink-900">Filters and sorting</summary>
                    <div class="mt-4">
                        @include('storefront.products.partials.filters', ['filters' => $filters, 'filterGroups' => $filterGroups, 'filterBrands' => collect(), 'prefix' => 'mobile'])
                    </div>
                </details>

                <h2 class="sr-only">{{ $brand->name }} products</h2>
                <div class="mb-4 flex flex-wrap items-center justify-between gap-2 text-sm text-ink-600">
                    <p>{{ number_format($products->total()) }} product{{ $products->total() === 1 ? '' : 's' }} from {{ $brand->name }}</p>
                    <p class="text-xs">Prices in KES, inclusive of VAT where shown.</p>
                </div>

                @include('storefront.products.partials.grid', ['products' => $products, 'emptyMessage' => 'No '.$brand->name.' products matched these filters.'])
            </div>
        </div>

        @if($brand->intro)
            <section class="mt-12 max-w-4xl">
                <h2 class="text-xl font-extrabold text-ink-900">About {{ $brand->name }}</h2>
                <div class="prose-content mt-3">{!! $brand->intro !!}</div>
            </section>
        @endif
    </div>
@endsection
