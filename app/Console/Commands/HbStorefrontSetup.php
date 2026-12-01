<?php

namespace App\Console\Commands;

use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\HomepageSection;
use App\Models\Page;
use App\Models\Redirect;
use App\Support\Settings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class HbStorefrontSetup extends Command
{
    protected $signature = 'hb:storefront:setup {--apply : Write settings, pages and guides (default is a dry-run)}';

    protected $description = 'Apply HB Technology storefront content, verified business details, pages, guides and legacy URL redirects';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $business = config('hb.business');
        $settings = $this->settings();

        $this->table(['Setting', 'Value'], collect($settings)->map(fn ($value, $key) => [$key, is_bool($value) ? ($value ? 'true' : 'false') : Str::limit((string) $value, 70)])->values()->all());

        if (! $apply) {
            $this->warn('Dry run only. Re-run with --apply to write the storefront settings and content.');

            return self::SUCCESS;
        }

        foreach ($settings as $key => $value) {
            Settings::set($key, $value);
        }

        $this->upsertPages();
        $this->upsertGuides();
        $this->retireOldGuides();
        $this->upsertHomepage();
        $this->upsertRedirects();

        Settings::flush();
        $this->forgetCaches();

        $this->info('HB Technology storefront setup applied.');

        return self::SUCCESS;
    }

    private function settings(): array
    {
        $business = config('hb.business');

        return [
            'business.name' => $business['name'],
            'business.legal_name' => $business['legal_name'],
            'business.phone' => $business['phone'],
            'business.whatsapp' => $business['whatsapp'],
            'business.email' => $business['email'],
            'business.support_email' => $business['email'],
            'business.address_line' => $business['address_line'],
            'business.city' => $business['city'],
            'business.postal_code' => '',
            'business.tax_pin' => '',
            'business.domain' => 'https://hbtechnology.co.ke',
            'business.map_url' => '',
            'social.facebook' => '',
            'social.instagram' => '',
            'social.linkedin' => '',
            'social.x' => '',
            'checkout.delivery_notice' => 'Delivery options and charges are confirmed at checkout. Ask us about delivery to your county before ordering.',
            'checkout.pickup_enabled' => true,
            'checkout.pickup_instructions' => 'Collect from Jamia Mall - G109/G146, Tubman Rd, Nairobi. Wait for our team to confirm that your order is ready for collection.',
            'checkout.returns_summary' => 'Contact us before returning an item so we can confirm the applicable process and conditions for your order.',
            'checkout.warranty_summary' => 'Warranty terms vary by product and manufacturer. Check the product page or ask us to confirm the applicable warranty before purchase.',
            'checkout.returns_days' => 0,
            'checkout.reservation_minutes' => 30,
            'tax.rate_percent' => 16,
            'tax.inclusive' => true,
            'tax.note' => 'Prices are displayed in Kenyan shillings and include 16% VAT where shown.',
            'seo.default_title' => 'HB Technology Limited | Computers, Laptops, Printers & Accessories in Kenya',
            'seo.default_description' => 'Shop genuine laptops, desktops, printers, UPS, monitors, networking and accessories at HB Technology Limited in Nairobi, Kenya. MPESA accepted.',
            'seo.ga4_id' => '',
            'seo.gsc_verification' => '',
            'seo.merchant_feed_enabled' => false,
            'analytics.require_consent' => true,
            'payments.bank_enabled' => false,
            'payments.bank_name' => '',
            'payments.bank_account_name' => '',
            'payments.bank_account_number' => '',
            'payments.bank_branch' => '',
        ];
    }

    private function upsertPages(): void
    {
        $pages = [
            [
                'title' => 'About HB Technology',
                'slug' => 'about-us',
                'position' => 1,
                'excerpt' => 'HB Technology Limited is a Nairobi-based ICT retailer supplying genuine laptops, desktops, printers, UPS units, monitors, networking and accessories across Kenya.',
                'body' => '<h2>About HB Technology Limited</h2><p>Founded with a vision to bridge the gap between high-end technology and the Kenyan consumer, HB Technology Ltd has grown into a leading retailer of IT hardware in Nairobi. We understand that a computer is more than a machine: it is a tool for education, a gateway for business and a platform for creativity.</p><h2>What we do</h2><p>We supply laptops, desktops and all-in-one computers, printers and consumables, uninterrupted power supplies, monitors, projectors, networking equipment, phones, tablets and accessories for homes, businesses, schools and institutions.</p><p>Our catalogue includes products from brands such as HP, Lenovo, Dell, Apple, Epson, APC, Asus, Samsung, Logitech, Microsoft and Starlink. Use the category and brand pages to compare models, or send us the exact model and quantity for a quotation.</p><h2>Why customers choose HB Technology</h2><ul><li><strong>Genuine products:</strong> we offer authentic equipment with manufacturer warranty support where applicable.</li><li><strong>Practical advice:</strong> our team helps you match the specification to the work you need to do.</li><li><strong>A wider technology range:</strong> from AI-capable laptops and business workstations to enterprise printing, UPS power protection and Starlink equipment.</li><li><strong>Local support:</strong> visit our shop at Jamia Mall on Tubman Road, Nairobi, or contact us by phone, email or WhatsApp.</li></ul><h2>Visit or contact us</h2><p>HB Technology Limited<br>Jamia Mall - G109/G146, Tubman Rd, Nairobi, Kenya<br>Phone: <a href="tel:+254794977023">+254 794 977023</a> / <a href="tel:+254717339980">+254 717 339980</a><br>Email: <a href="mailto:info@hbtechnology.co.ke">info@hbtechnology.co.ke</a><br>MPESA Till: 4005479</p><p><a class="btn btn-primary" href="/products">Browse products</a> <a class="btn btn-secondary" href="/contact">Contact us</a></p>',
            ],
            [
                'title' => 'Delivery',
                'slug' => 'delivery',
                'position' => 2,
                'excerpt' => 'How HB Technology confirms delivery and pickup arrangements for orders.',
                'body' => '<h2>Delivery and pickup</h2><p>Delivery options, charges and lead times are confirmed at checkout where configured, or by our team before dispatch. If your county does not show a delivery method, contact us with the items and delivery location so we can confirm the arrangement.</p><h2>Pickup</h2><p>You can collect an order from our shop at Jamia Mall - G109/G146, Tubman Rd, Nairobi. Wait for our team to confirm that the order is ready before travelling. Bring your order number and identification.</p><h2>Address details</h2><p>Provide a county, town or area, a delivery address or landmark, and a reachable phone number. Delivery notes can help with access instructions.</p><h2>Payment and dispatch</h2><p>Orders are dispatched or released for collection after the payment arrangement has been confirmed by our team. Do not send payment to an account that has not been confirmed through an official HB Technology channel.</p><p>Questions? <a href="/contact">Contact us</a> with your order number.</p>',
            ],
            [
                'title' => 'Returns and Refunds',
                'slug' => 'returns-and-refunds',
                'position' => 3,
                'excerpt' => 'How to request a return or refund from HB Technology.',
                'body' => '<h2>Before returning an item</h2><p>Contact HB Technology with your order number, the product and the reason for the return. Wait for written instructions before sending anything back. Unauthorised returns may be difficult to trace.</p><h2>Condition and packaging</h2><p>Where a return is accepted, items are generally expected to be unused and in their original packaging with included accessories and documentation. The applicable conditions can vary by product and supplier, so our team will confirm them for your order.</p><h2>Faults and warranty</h2><p>If an item is faulty, include a clear description and any photographs or diagnostic information requested by our team. Warranty assessment may involve the manufacturer or an authorised service provider. Do not attempt repairs that could void warranty cover.</p><h2>Refunds</h2><p>Approved refunds are processed using an appropriate method after the returned item has been inspected and the payment has been verified. Timing depends on the payment method and the verification step.</p><p>Start a return request through the <a href="/contact">contact page</a>.</p>',
            ],
            [
                'title' => 'Warranty',
                'slug' => 'warranty',
                'position' => 4,
                'excerpt' => 'Warranty cover depends on the product and the manufacturer.',
                'body' => '<h2>Manufacturer warranty</h2><p>Many products carry a manufacturer warranty. The applicable duration, coverage and exclusions are determined by the manufacturer and the specific product. Product descriptions may state a warranty where the source provides one; otherwise ask us to confirm before purchase.</p><h2>Proof of purchase</h2><p>Keep your order confirmation and invoice. They may be required when making a warranty claim.</p><h2>What is not covered</h2><p>Warranty cover normally excludes damage caused by incorrect installation, power problems, liquid ingress, physical damage, unauthorised modification or use outside the manufacturer’s published conditions. Confirm the exact exclusions for your product.</p><h2>Making a claim</h2><p>Contact us with your order number, the product serial number where available, and a description of the fault. We will explain the next step and whether the item needs to be assessed by the manufacturer or an authorised service partner.</p>',
            ],
            [
                'title' => 'Privacy Policy',
                'slug' => 'privacy-policy',
                'position' => 5,
                'excerpt' => 'How HB Technology collects and uses personal data.',
                'body' => '<h2>Data we collect</h2><p>We collect the details needed to process orders, quotations and support requests, such as your name, email address, phone number, delivery details and order history. Account holders also have a password hash and saved addresses. Payment providers process payment credentials; HB Technology does not ask for your M-PESA PIN.</p><h2>Why we use it</h2><p>We use personal data to fulfil orders, respond to quotations and enquiries, provide support, prevent fraud, maintain business records and meet legal obligations. Optional analytics is only loaded according to the consent settings configured for the storefront.</p><h2>Sharing</h2><p>Data may be shared with service providers needed to operate the business, such as hosting, email, delivery and payment providers, subject to appropriate safeguards. We do not sell customer data.</p><h2>Retention and your choices</h2><p>Retention periods are reviewed by HB Technology and may be affected by accounting, tax, fraud-prevention and legal requirements. Signed-in customers can download their account data and request deletion from the privacy page in their account. Some transaction records may need to be retained.</p><h2>Security</h2><p>We use server-side validation, access controls, rate limits and secure session settings. No system can guarantee absolute security. Report a concern through the <a href="/contact">contact page</a>.</p><h2>Contact</h2><p>Contact HB Technology using the details on the <a href="/contact">contact page</a> for privacy questions.</p>',
            ],
            [
                'title' => 'Terms and Conditions',
                'slug' => 'terms-and-conditions',
                'position' => 6,
                'excerpt' => 'Terms for using the HB Technology website and placing orders.',
                'body' => '<h2>Product information</h2><p>We aim to describe products accurately using the information available from the manufacturer and our catalogue. Specifications can change between hardware revisions. If a specification is unknown, it is left unknown rather than guessed. Confirm critical details before purchase.</p><h2>Prices and availability</h2><p>Prices are shown in Kenyan shillings and include VAT where indicated. Catalogue prices and availability are controlled by HB Technology and may change. A product marked as quotation-only does not display a selling price until our team provides one.</p><h2>Orders and payment</h2><p>An order is only treated as paid after payment has been confirmed by our team or a verified payment provider. A browser redirect or screenshot is not proof of payment. Stock may be reserved temporarily and released if payment is not confirmed within the configured window.</p><h2>Delivery and returns</h2><p>Delivery and pickup arrangements are confirmed by our team or shown at checkout. Returns and warranty are handled under the applicable HB Technology and manufacturer terms.</p><h2>Acceptable use</h2><p>Do not attempt to disrupt the website, access administration areas without authorisation, scrape at abusive rates, or submit false reviews or payment claims.</p><h2>Contact</h2><p>Questions about these terms? <a href="/contact">Contact us</a>.</p>',
            ],
            [
                'title' => 'Frequently Asked Questions',
                'slug' => 'faq',
                'position' => 7,
                'excerpt' => 'Common questions about ordering, delivery, payment and product information.',
                'body' => '<h2>Can I buy without an account?</h2><p>Yes. Guest checkout is available where a product has an approved online price. An account lets you save addresses, track orders and keep a wishlist.</p><h2>How do I pay?</h2><p>Available payment methods are shown at checkout. If no online method is configured, place the order and our team will contact you to arrange payment. You can also pay through the HB Technology MPESA Till 4005479 after confirming the amount with our team.</p><h2>How do I know payment was received?</h2><p>Your order page shows the payment status. If in doubt, contact us with the order number before paying again.</p><h2>How do I find a specific model?</h2><p>Use the search box to enter a product name, brand, model number or the internal SKU shown on the product page. You can also browse by category and brand.</p><h2>Are the specifications verified?</h2><p>Product descriptions and specifications come from the catalogue information available to us. Where a detail is unknown, it is left blank. Always confirm critical compatibility details against the manufacturer datasheet for the exact model.</p><h2>Can I request a bulk quotation?</h2><p>Yes. Use the <a href="/quote">quotation form</a> to send several models and quantities, or describe your project.</p>',
            ],
        ];

        foreach ($pages as $page) {
            $existing = Page::withTrashed()->where('slug', $page['slug'])->first();

            if (! $existing && $page['slug'] === 'about-us') {
                $existing = Page::withTrashed()->where('slug', 'about')->first();
            }

            $attributes = [
                'title' => $page['title'],
                'slug' => $page['slug'],
                'excerpt' => $page['excerpt'],
                'body' => $page['body'],
                'template' => in_array($page['slug'], ['privacy-policy', 'terms-and-conditions', 'returns-and-refunds', 'warranty', 'delivery'], true) ? 'policy' : 'default',
                'status' => 'published',
                'published_at' => now(),
                'is_indexable' => true,
                'show_in_footer' => true,
                'position' => $page['position'],
                'meta_title' => $page['title'].' | HB Technology Limited',
                'meta_description' => $page['excerpt'],
            ];

            if ($existing) {
                $existing->forceFill($attributes)->save();
                if ($existing->trashed()) {
                    $existing->restore();
                }
            } else {
                Page::query()->create($attributes);
            }
        }
    }

    private function upsertGuides(): void
    {
        $buying = ArticleCategory::query()->firstOrCreate(['slug' => 'buying-guides'], ['name' => 'Buying guides', 'position' => 0]);
        $setup = ArticleCategory::query()->firstOrCreate(['slug' => 'setup-guides'], ['name' => 'Setup guides', 'position' => 1]);

        $articles = [
            [
                'title' => 'How to choose a laptop in Kenya: a practical buying checklist',
                'slug' => 'choose-a-laptop-kenya',
                'category' => $buying->id,
                'type' => 'buying',
                'excerpt' => 'Processor, memory, storage, display, ports and warranty: what to compare before buying a laptop for work, study or gaming.',
                'body' => '<p>A laptop is a long-term purchase. The right choice depends on the work you do, the software you use and how portable you need the machine to be. Use this checklist to compare models available at HB Technology.</p><h2>1. Start with the workload</h2><p>Documents, email and browsing need a modest processor and enough memory to keep several applications open. Design, video editing, engineering software and gaming need a stronger processor, more memory and, in many cases, dedicated graphics. Tell us what you need the laptop to do rather than choosing only by brand.</p><h2>2. Check memory and storage together</h2><p>8GB of memory is a practical minimum for comfortable everyday multitasking; 16GB or more is common for creative and professional work. Storage needs depend on whether you keep large files locally. Confirm whether the memory and storage are upgradeable for the exact model.</p><h2>3. Look at the display and keyboard</h2><p>Screen size affects portability as well as comfort. Check resolution, panel type and brightness. If you type for long periods, try the keyboard layout and confirm whether it is backlit. Touchscreens and convertible hinges are useful only if you will use them.</p><h2>4. Confirm ports and connectivity</h2><p>Check USB ports, HDMI, Ethernet, the charger type and Wi-Fi support against the devices you use. Some thin laptops need adapters for common connections.</p><h2>5. Confirm condition and warranty</h2><p>New, ex-UK and refurbished laptops may look similar in a listing. Confirm the condition, what is included, battery health where applicable and the warranty that applies to that unit. Keep your invoice.</p><h2>6. Compare the exact model</h2><p>Manufacturers sell several configurations under similar names. Confirm the model number, processor generation, memory, storage and graphics before paying. Browse <a href="/categories/laptops">laptops</a>, <a href="/categories/macbooks">MacBooks</a> or <a href="/categories/gaming-laptops">gaming laptops</a>, or <a href="/quote">request a quotation</a> for a specific configuration.</p>',
            ],
            [
                'title' => 'Printer buying guide: inkjet, EcoTank, laser or dot matrix?',
                'slug' => 'printer-buying-guide-kenya',
                'category' => $buying->id,
                'type' => 'buying',
                'excerpt' => 'How to choose between inkjet, EcoTank, laser and dot-matrix printers by volume, colour needs and consumable costs.',
                'body' => '<p>Printer prices are only part of the cost. Paper, ink, toner, maintenance and downtime matter over the life of the machine. Start with the type of printing you do and how often.</p><h2>Inkjet and EcoTank</h2><p>Inkjet printers suit colour documents, photos and low-to-moderate volumes. EcoTank models use refillable ink tanks and can reduce consumable costs for suitable volumes. Check the cost per page and the correct ink bottles for the exact model.</p><h2>Laser printers</h2><p>Laser printers are often a better fit for frequent text documents and shared office work. Compare print speed, recommended monthly volume, duplex printing, network connectivity and genuine toner yield.</p><h2>Dot-matrix printers</h2><p>Dot-matrix printers are used for multipart forms, receipts and continuous stationery. Confirm the number of copies needed, paper width, connectivity and ribbon availability.</p><h2>Check consumables before you buy</h2><p>Use the printer model number to confirm the correct cartridge, toner or ink. Cartridges that look similar may not fit. Check whether the printer ships with a starter cartridge and whether you need a standard or high-capacity replacement.</p><h2>Browse printers</h2><p>Compare <a href="/categories/printers">printers</a>, <a href="/categories/inkjet-ecotank-printers">inkjet and EcoTank models</a>, <a href="/categories/laser-printers">laser printers</a>, <a href="/categories/printer-ink-and-toners">inks and toners</a> or <a href="/categories/dot-matrix-printers">dot-matrix printers</a>. For office quantities, <a href="/quote">send us a quotation request</a>.</p>',
            ],
            [
                'title' => 'How to size a UPS for your computer or office equipment',
                'slug' => 'how-to-size-a-ups-kenya',
                'category' => $setup->id,
                'type' => 'guide',
                'excerpt' => 'A simple way to estimate UPS capacity, outlets and runtime expectations before buying backup power.',
                'body' => '<p>A UPS provides short-term backup power and surge protection during outages. It is not a long-term generator replacement. Sizing it correctly protects your equipment and avoids overloading the unit.</p><h2>1. List the equipment to protect</h2><p>Start with the devices that must stay on: desktop computers, monitors, network equipment, CCTV recorders or a small server. Add up their power requirements in watts where available. If only VA is shown, use the manufacturer’s power-factor information rather than assuming watts equal VA.</p><h2>2. Leave headroom</h2><p>Choose a UPS with capacity above your calculated load, allowing for startup surges and future additions. A unit that runs close to its maximum load may provide very little runtime.</p><h2>3. Decide what runtime you need</h2><p>Runtime depends on the load and the battery. A small UPS may provide only a few minutes to save work and shut down safely. Larger units can support longer outages, but the runtime at your load should be confirmed for the exact model.</p><h2>4. Check outlets and features</h2><p>Confirm the number and type of outlets, whether battery-backed and surge-only outlets are separated, and whether the unit needs a specific input plug. For network equipment, check whether pure sine-wave output or monitoring is required.</p><h2>5. Plan battery replacement</h2><p>UPS batteries age. Ask about replacement batteries and warranty terms for the model you choose. Keep the UPS ventilated and do not exceed the manufacturer’s load guidance.</p><p>Compare <a href="/categories/uninterrupted-power-supply-ups">UPS units</a>, <a href="/categories/apc-ups">APC UPS</a> and <a href="/categories/mercury-ups">Mercury UPS</a>, or <a href="/quote">send us your equipment list</a> for help.</p>',
            ],
        ];

        foreach ($articles as $article) {
            Article::query()->updateOrCreate(
                ['slug' => $article['slug']],
                [
                    'article_category_id' => $article['category'],
                    'title' => $article['title'],
                    'excerpt' => $article['excerpt'],
                    'body' => $article['body'],
                    'type' => $article['type'],
                    'author_name' => 'HB Technology Editorial',
                    'status' => 'published',
                    'published_at' => now(),
                    'reading_minutes' => max(3, (int) ceil(str_word_count(strip_tags($article['body'])) / 200)),
                    'is_indexable' => true,
                    'meta_title' => $article['title'].' | HB Technology Limited',
                    'meta_description' => $article['excerpt'],
                ]
            );
        }
    }

    private function retireOldGuides(): void
    {
        Article::query()
            ->whereIn('slug', [
                'choose-network-switch-small-office',
                'planning-outdoor-wireless-link',
                'fibre-connectors-sc-lc-upc-apc',
                'confirm-before-ordering-project-equipment',
            ])
            ->update([
                'status' => 'draft',
                'is_indexable' => false,
                'published_at' => null,
                'updated_at' => now(),
            ]);
    }

    private function upsertHomepage(): void
    {
        HomepageSection::query()->updateOrCreate(
            ['key' => 'hero'],
            [
                'title' => 'Genuine technology for work, study and business.',
                'subtitle' => 'Laptops, desktops, printers, UPS, monitors, networking and accessories from HB Technology in Nairobi. Compare models in KES and confirm availability with our team.',
                'is_active' => true,
                'position' => 0,
            ]
        );
    }

    private function upsertRedirects(): void
    {
        $redirects = [
            '/about-us' => '/pages/about-us',
            '/about' => '/pages/about-us',
            '/contact-us' => '/contact',
            '/blog' => '/guides',
            '/privacy' => '/pages/privacy-policy',
            '/terms' => '/pages/terms-and-conditions',
            '/returns' => '/pages/returns-and-refunds',
            '/warranty' => '/pages/warranty',
            '/delivery' => '/pages/delivery',
            '/faq' => '/pages/faq',
        ];

        foreach ($redirects as $from => $to) {
            Redirect::query()->updateOrCreate(
                ['from_path' => Redirect::normalisePath($from)],
                [
                    'to_path' => Redirect::normalisePath($to),
                    'status_code' => 301,
                    'is_active' => true,
                    'note' => 'HB storefront migration',
                ]
            );
        }
    }

    private function forgetCaches(): void
    {
        foreach ([
            'tajira.menu.header', 'tajira.menu.footer', 'tajira.nav.header', 'tajira.nav.footer',
            'tajira.brands.active', 'tajira.home.sections', 'tajira.home.featured',
            'tajira.home.categories', 'tajira.home.brands', 'tajira.home.guides',
            'tajira.footer.pages', 'sitemap.index.v1',
            'sitemap.pages.v1', 'sitemap.categories.v1', 'sitemap.brands.v1',
            'sitemap.products.v1', 'sitemap.articles.v1', 'sitemap.collections.v1',
        ] as $key) {
            cache()->forget($key);
        }
    }
}
