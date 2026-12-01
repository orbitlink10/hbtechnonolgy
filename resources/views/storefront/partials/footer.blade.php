@php
    $menuCategories = $menuCategories ?? collect();
    $menuBrands = $menuBrands ?? collect();
    $footerPages = $footerPages ?? collect();
    $navFooter = $navFooter ?? collect();
    $till = config('hb.business.mpesa_till');
    $secondaryPhone = config('hb.business.secondary_phone');
@endphp
<footer class="mt-16 bg-brand-950 text-ink-200">
    <div class="container-page grid gap-10 py-12 md:grid-cols-2 lg:grid-cols-[1.2fr_0.8fr_0.8fr_1fr]">
        <div>
            <a href="{{ route('home') }}" class="flex items-center gap-3">
                <img src="{{ asset('images/hb-logo.png') }}" alt="{{ setting('business.name', 'HB Technology Limited') }}" width="56" height="56" class="h-12 w-12 rounded-lg bg-white object-contain p-1">
                <span class="text-lg font-extrabold leading-tight text-white">HB Technology<small class="block text-[10px] font-bold uppercase tracking-[0.18em] text-brand-300">Limited</small></span>
            </a>
            <p class="mt-4 max-w-sm text-sm leading-6 text-brand-100/80">
                Genuine laptops, desktops, printers, UPS units, monitors, networking and accessories for homes, businesses and institutions in Kenya.
            </p>
            <div class="mt-5 space-y-2 text-sm">
                @if(setting('business.address_line'))
                    <p class="flex gap-2"><span class="text-accent-300" aria-hidden="true">&#9679;</span><span>{{ setting('business.address_line') }}, {{ setting('business.city') }}, Kenya</span></p>
                @endif
                @if(setting('business.phone'))
                    <p class="flex gap-2"><span class="text-accent-300" aria-hidden="true">&#9679;</span><a class="hover:text-white" href="{{ tel_url() }}">{{ setting('business.phone') }}</a></p>
                @endif
                @if($secondaryPhone)
                    <p class="flex gap-2"><span class="text-accent-300" aria-hidden="true">&#9679;</span><a class="hover:text-white" href="tel:{{ preg_replace('/[^\d+]/', '', $secondaryPhone) }}">{{ $secondaryPhone }}</a></p>
                @endif
                @if(setting('business.email'))
                    <p class="flex gap-2"><span class="text-accent-300" aria-hidden="true">&#9679;</span><a class="hover:text-white" href="mailto:{{ setting('business.email') }}">{{ setting('business.email') }}</a></p>
                @endif
            </div>
            @if(whatsapp_url())
                <a href="{{ whatsapp_url('Hello HB Technology, I would like help with a product.') }}" target="_blank" rel="noopener noreferrer" class="mt-5 inline-flex items-center gap-2 rounded-lg border border-white/15 bg-white/5 px-3 py-2 text-sm font-semibold text-white hover:bg-white/10">
                    Chat on WhatsApp
                </a>
            @endif
        </div>

        <div>
            <h2 class="text-xs font-bold uppercase tracking-[0.16em] text-white">Shop by category</h2>
            <ul class="mt-4 space-y-2.5 text-sm text-brand-100/80">
                @foreach($menuCategories->take(8) as $category)
                    <li><a class="hover:text-white" href="{{ route('categories.show', $category->slug) }}">{{ $category->name }}</a></li>
                @endforeach
                <li><a class="font-semibold text-accent-300 hover:text-accent-200" href="{{ route('products.index') }}">All products</a></li>
            </ul>
        </div>

        <div>
            <h2 class="text-xs font-bold uppercase tracking-[0.16em] text-white">Popular brands</h2>
            <ul class="mt-4 space-y-2.5 text-sm text-brand-100/80">
                @foreach($menuBrands->take(8) as $brand)
                    <li><a class="hover:text-white" href="{{ route('brands.show', $brand->slug) }}">{{ $brand->name }}</a></li>
                @endforeach
                <li><a class="font-semibold text-accent-300 hover:text-accent-200" href="{{ route('brands.index') }}">All brands</a></li>
            </ul>
        </div>

        <div>
            <h2 class="text-xs font-bold uppercase tracking-[0.16em] text-white">Help and information</h2>
            <ul class="mt-4 space-y-2.5 text-sm text-brand-100/80">
                @foreach($footerPages as $page)
                    <li><a class="hover:text-white" href="{{ route('pages.show', $page->slug) }}">{{ $page->title }}</a></li>
                @endforeach
                @foreach($navFooter as $link)
                    <li><a class="hover:text-white" href="{{ $link->url ?: '#' }}">{{ $link->label }}</a></li>
                @endforeach
                <li><a class="hover:text-white" href="{{ route('contact') }}">Contact us</a></li>
                <li><a class="hover:text-white" href="{{ route('guides.index') }}">Buying guides</a></li>
                <li><a class="hover:text-white" href="{{ route('orders.track') }}">Track an order</a></li>
                <li><a class="hover:text-white" href="{{ route('quotes.create') }}">Request a quotation</a></li>
            </ul>

            <div class="mt-5 rounded-xl border border-white/10 bg-white/5 p-3 text-xs leading-5 text-brand-100/80">
                @if($till)
                    <p class="font-bold text-white">M-PESA Till {{ $till }}</p>
                @endif
                <p class="mt-1">Payment arrangements are confirmed at checkout or by our team. Prices are in Kenyan shillings and include VAT where shown.</p>
            </div>
        </div>
    </div>

    <div class="border-t border-white/10">
        <div class="container-page flex flex-col gap-2 py-4 text-xs text-brand-200/70 sm:flex-row sm:items-center sm:justify-between">
            <p>&copy; {{ date('Y') }} {{ setting('business.legal_name') ?: setting('business.name', 'HB Technology Limited') }}. All rights reserved.</p>
            <div class="flex flex-wrap gap-4">
                <a class="hover:text-white" href="{{ route('pages.show', 'privacy-policy') }}">Privacy</a>
                <a class="hover:text-white" href="{{ route('pages.show', 'terms-and-conditions') }}">Terms</a>
                <a class="hover:text-white" href="{{ route('pages.show', 'returns-and-refunds') }}">Returns</a>
                <a class="hover:text-white" href="{{ route('pages.show', 'warranty') }}">Warranty</a>
                <a class="hover:text-white" href="{{ route('sitemaps.index') }}">Sitemap</a>
            </div>
        </div>
    </div>
</footer>
