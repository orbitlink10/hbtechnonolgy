@extends('layouts.storefront')

@section('content')
    <div class="border-b border-ink-200 bg-white">
        <div class="container-page py-6">
            <x-breadcrumbs :crumbs="[['name' => 'Home', 'url' => '/'], ['name' => 'Brands', 'url' => route('brands.index')]]" />
            <p class="mt-4 text-xs font-bold uppercase tracking-[0.16em] text-brand-700">HB Technology catalogue</p>
            <h1 class="mt-2 text-3xl font-extrabold tracking-tight text-ink-900 sm:text-4xl">Shop by brand</h1>
            <p class="mt-3 max-w-3xl text-sm leading-6 text-ink-600">Browse genuine laptops, printers, UPS units, monitors, networking and accessories by the brands we stock. Use the category pages to compare models by specification.</p>
        </div>
    </div>

    <div class="container-page py-8">
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5">
            @forelse($brands as $brand)
                <a href="{{ route('brands.show', $brand->slug) }}" class="group card flex flex-col items-center justify-between gap-3 p-4 text-center hover:border-brand-300 hover:shadow-md">
                    <span class="flex h-16 w-full items-center justify-center">
                        @if($brand->logo_path)
                            <img src="{{ asset('storage/'.$brand->logo_path) }}" alt="{{ $brand->name }}" width="160" height="70" loading="lazy" decoding="async" class="max-h-14 w-full object-contain">
                        @else
                            <span class="flex h-12 w-12 items-center justify-center rounded-xl bg-brand-50 text-sm font-extrabold text-brand-800">{{ strtoupper(substr($brand->name, 0, 2)) }}</span>
                        @endif
                    </span>
                    <span>
                        <span class="block text-sm font-bold text-ink-900 group-hover:text-brand-700">{{ $brand->name }}</span>
                        <span class="text-xs text-ink-500">{{ $brand->published_products_count }} product{{ $brand->published_products_count === 1 ? '' : 's' }}</span>
                    </span>
                </a>
            @empty
                <p class="col-span-full rounded-xl border border-dashed border-ink-300 bg-white p-8 text-sm text-ink-600">No brands are published yet.</p>
            @endforelse
        </div>
    </div>
@endsection
