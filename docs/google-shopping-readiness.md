# Google Shopping readiness — 29 November 2026

**Decision: pending; do not launch.** Implementation and automated testing were performed in the local XAMPP workspace, not on a remote staging deployment. No production catalogue changes, Merchant Center submissions, campaigns, payments, or ad spend were made. Existing storefront design, product routes, categories and quotation flow are retained.

## Evidence and scope

Acceptance references checked on 29 November 2026:

- [Google product data specification](https://support.google.com/merchants/answer/7052112)
- [Checkout requirements](https://support.google.com/merchants/answer/9158778)
- [Supported languages and currencies](https://support.google.com/merchants/answer/160637) (English, Kenya, KES)
- [2026 specification changes](https://support.google.com/merchants/answer/16989427) (500 × 500 minimum image enforcement begins 31 January 2027). This integration uses that stricter image threshold now as a launch quality rule.

**Verified local inventory:** 555 products, 545 published, 555 quote-only, zero with an actual published selling price, zero variants and two image records. Active fulfilment: one pickup method. M-Pesa and card gateways are disabled. This local database is not a current copy of production.

**Local eligibility: 0 eligible, 555 excluded.** [Full machine-readable audit](catalogue/shopping-audit.json) contains each affected SKU, all applicable reasons, review fingerprint and proposed field mapping. Reasons overlap; their counts must not be added. [XML preview](catalogue/shopping-preview.xml) is well-formed and deliberately empty. It is not an approved Merchant Center data source.

| Local exclusion | Affected offers | Status |
| --- | ---: | --- |
| Quote-only / no actual selling price | 555 | Verified |
| No initial in-stock offer | 555 | Verified |
| No reviewed title, condition, image, physical/shippable status, actual price and online-purchase evidence | 555 | Pending owner verification |
| HTTPS product and image URLs unavailable in local HTTP configuration | 555 | Verified local limitation |
| Store checkout verification gate closed | 555 | Pending |
| Not indexable | 543 | Verified |
| Incomplete model/description/category | 543 | Verified |
| Manufacturer identifiers not established | 543 | Pending |
| Unpublished | 10 | Verified |
| Image below 500 × 500 launch threshold | 1 | Verified |

## Public-site audit (read only)

Production differs from local data. These observations must not be used to overwrite local prices or stock, and the local count above is not a production eligibility count.

| Finding | Evidence / affected item | Status / required action |
| --- | --- | --- |
| Price and purchase claim conflict | [TPLINK-TL-SG108](https://tajira.co.ke/products/tp-link-tl-sg108-8-port-gigabit-desktop-switch): KES 3,299, in stock and Add to Cart, but overview also calls it quotation-only | Verified conflict; owner must reconcile commercial record and descriptive content |
| Additional priced products | [Home page](https://tajira.co.ke/): MikroTik RB941-2nD-TC and E60iUGS also display prices | Verified displayed prices only; selling-price provenance, stock, checkout and identifiers pending |
| Delivery policy is a template | [Delivery](https://tajira.co.ke/pages/delivery) explicitly awaits approval; no verified coverage/rates/lead times | Verified blocker; owner must supply and publish actual terms |
| Returns policy is a template | [Returns and refunds](https://tajira.co.ke/pages/returns-and-refunds) explicitly awaits replacement; no fixed return window or refund timeframe | Verified blocker; owner must supply window, eligibility, method, costs, refund method/timing and return destination |
| Contact links exist | Phone, sales email, Nairobi locality and policy links are visible in footer | Verified visibility only; legal identity, physical address and consistency across pages pending owner confirmation |

No account-level Merchant Center diagnostics were accessible. These are website audit findings, not claimed Google disapprovals. A full production SKU inventory, live URL/image crawl, and actual mobile payment journey are pending deployment/account access.

## Integration and field mapping

Existing native Laravel RSS/XML integration was hardened; no WordPress plugin or separate catalogue was introduced.

**Intended production URL:** `https://tajira.co.ke/feeds/google-merchant.xml` (optional `?token=...` if configured). This URL is not claimed deployed or enabled. Local feed remains disabled through its existing setting. Tokens must be kept out of public documentation and must match the Merchant Center scheduled-fetch URL.

| Merchant attribute | Source / rule |
| --- | --- |
| id | Frozen `merchant_feed_id` after first served export; initially existing product SKU if ≤50 characters, otherwise `product-{database id}`; variants `variant-{id}`. Never reuse identifiers for different products. |
| title | Explicit reviewed title; Brand + Exact Model + Product Type + Key Differentiator, ≤150 characters. Review against manufacturer evidence; no invented specifications. |
| description | Catalogue description, fallback short description; HTML removed/entities decoded, ≤5,000 characters; no fallback to product name. Conflicting quotation-only copy blocks purchasable offers. |
| link | Existing product route; genuine variants append `?variant={id}`, server selects that variant or returns 404. |
| image_link | Same primary catalogue image as page/schema; HTTPS, non-placeholder, recorded dimensions ≥500 each. Human review must confirm exact product, sharpness, crawlability, no overlays/watermarks, and real image availability. |
| price | `Product::effectivePriceMinor(variant)` / 100, two decimals + `KES`; same method used by cart and checkout. Active sale dates remain live. Only positive, verified actual selling prices and tax-inclusive offers qualify for this launch. |
| availability | Unreserved physical stock; initially sold-out products excluded. Previously served offers remain with same ID as `out_of_stock`; oversell/backorders without verified dates excluded. |
| condition | Reviewed `new`, `used` or `refurbished`; also displayed on page and reflected in Offer schema. |
| brand, mpn, gtin | Catalogue manufacturer identifiers, variant-specific where applicable; GTIN digits, supported length and check digit validated. Human review establishes authenticity/assignment. Internal SKU never substituted for GTIN. |
| identifier_exists | `no` only with explicit reviewer declaration that applicable manufacturer identifiers do not exist. Missing data alone never implies `no`. Conflicting declarations excluded. Otherwise requires valid GTIN or brand + MPN. |
| product_type | Existing category ancestor path, preserving taxonomy. |
| google_product_category | Optional explicitly reviewed Google taxonomy ID/path, not guessed. Check against Google's current taxonomy during review. |
| item_group_id | `product-{parent id}` for genuine variants with supported differentiating attributes. Parent is not submitted as another offer. |
| variant attributes | Supported color, size, material, pattern, age_group, gender, size_type and size_system from the variant catalogue record. Unsupported grouping is excluded rather than invented. Parent image can qualify only if reviewer verifies it represents that exact variant. |

Price, stock and timed sale changes are read on every feed request; the old one-hour cache was removed and the response is `no-store`. There is no background static feed to become stale. Feed fetches record **first export**, not proof of actual Google submission/approval. Preview/audit commands never record export. Permanently unqualified, deleted, unpublished and quote-only records disappear on the next fetch. Duplicate IDs are excluded with affected SKUs reported.

An explicit review is bound by SHA-256 fingerprint to catalogue identity, manufacturer identifiers, primary image metadata, description, category, and approved regular/sale prices. Changes to these require a fresh review. Stock and sale-date transitions do not. Ensure price updates are accompanied by timely re-review; temporary omission is preferable to exporting unverified commercial data.

## Owner review and staging procedure

1. Deploy the branch to an isolated HTTPS staging host using a production database copy with sensitive customer data removed. Do not seed over production. Run `php artisan migrate --force`, link public storage, build assets and apply the existing staging protection. Keep staging protected/noindex and do not submit its URLs to Merchant Center.
2. Set the correct staging `APP_URL`/asset origin. Run `php artisan merchant:audit --output=storage/app/merchant-audit.json --xml=storage/app/merchant-preview.xml`. The JSON includes all SKU exclusions and review fingerprints. Repeat on production after the approved deployment because URLs/data differ.
3. Catalogue owner verifies actual KES selling price, stock, model/revision, manufacturer page/datasheet, brand/identifiers, condition, English content and exact imagery. Remove obsolete quote-only text only after confirming the record is genuinely purchasable. Supply actual delivery coverage/costs and approved business/return policies; do not fill these with example terms.
4. Prepare a JSON array of explicit reviews using the template below. Use actual values and the current audit fingerprint. Store evidence files privately; the example placeholders are never valid product evidence. Run `php artisan merchant:review path/to/reviews.json`; stale fingerprints reject the entire batch. Run the audit again.
5. Configure and test a real supported online gateway on staging using its sandbox credentials. At mobile and desktop widths, open the exact offer URL, add to cart, choose delivery county/method, inspect delivery fee and final KES total, complete sandbox payment, confirm server-verified paid order and stock deduction. No quote/phone/WhatsApp confirmation may be necessary. Confirm failed/cancelled/late callbacks do not record a purchase. These actual browser/payment checks remain pending.
6. Only after these store-level checks pass, set `MERCHANT_CHECKOUT_VERIFIED=true`. Enable the existing `seo.merchant_feed_enabled` setting through admin (stored settings override env defaults). Keep the gate false while policies, shipping or online payment are unresolved. Do not mark catalogue reviews verified solely to obtain feed entries.
7. For previously submitted offers, migrate known accepted IDs into `merchant_feed_id` and establish export history before turning on the new feed. Never recreate accepted offers with different IDs. Verify the initial out-of-stock handling against the actual existing Merchant Center inventory, which was unavailable here.

Review file shape (one row per actual offer, repeat separately for variants):

```json
[
  {
    "product_id": 1,
    "variant_id": null,
    "fingerprint": "COPY_CURRENT_64_CHARACTER_AUDIT_FINGERPRINT",
    "title": "COPY_VERIFIED_BRAND_MODEL_TYPE_DIFFERENTIATOR",
    "reviewer": "ACTUAL_REVIEWER_NAME",
    "manufacturer_url": "https://ACTUAL_MANUFACTURER_PRODUCT_URL",
    "condition": "new",
    "identifiers_absent": false,
    "physical": true,
    "shippable": true,
    "actual_price_verified": true,
    "image_verified": true,
    "online_purchase_verified": true,
    "google_product_category": null
  }
]
```

`identifiers_absent` must reflect actual manufacturer research. Use an available manufacturer identification/documentation URL even for genuinely unbranded goods; if no reliable evidence exists, leave the offer excluded for manual review.

## Merchant Center / Ads owner steps

All rows below are **pending account access**; no Merchant Center approval is claimed.

| Step | Owner action / evidence required |
| --- | --- |
| Verify and claim | In the intended Merchant Center account, verify HTTPS `tajira.co.ke` using an approved method and claim it. Resolve ownership conflicts through the legitimate account owner. Record account ID and claim evidence. |
| Country / language | Add Kenya as country of sale; create English data source using KES. Confirm these settings in the account. |
| Data source | Add scheduled fetch for the final production feed URL, choose the available recurring frequency, and perform Fetch now. Confirm successful parsing and actual processed item count. Do not submit the intentionally empty local preview. |
| Prompt synchronization | Enable automatic item updates for supported price/availability fields using matching schema; schedule recurring fetches. Measure an approved price/stock update through to Merchant Center. If scheduled fetch latency is insufficient, connect Merchant API for immediate item updates; account/API access is required. Website freshness alone does not prove Google ingestion freshness. |
| Shipping | Configure Kenya service regions, actual costs, handling/transit times, cutoff/minimum order rules where applicable, matching verified checkout. Do not assume nationwide or free delivery. |
| Returns | Configure approved policy URL, applicable country, window, methods and costs to match the published policy. |
| Ads link | Confirm the exact Google Ads customer ID with owner, link it, and accept the link in the correct account. Do not create or activate campaigns. |
| Diagnostics | Inspect Needs attention and account issues after processing; export issue code + affected SKU/offer ID. Fix and re-fetch/review, then report approval only when visible in the account. |

## Tracking and validation

Added optional `GOOGLE_ADS_ID=AW-…` and `GOOGLE_ADS_PURCHASE_LABEL=…` configuration. Set these to the owner's actual purchase conversion action; no IDs/labels were invented or activated. Existing GA4 configuration remains supported. Ads-only configurations now show the consent banner too.

Paid order pages send an explicit Google Ads conversion with actual `order.total_minor / 100`, order currency and unique order number as `transaction_id`. Unpaid orders render no purchase sender. GA4 purchase and Ads conversion are separate destination calls. Quotation requests retain their separate `quotation_request` event and never invoke this purchase code. Avoid configuring a second GTM/GA4-imported primary Ads purchase conversion for the same sale; inspect the actual account setup first.

Consent is checked before transmission; granting consent later on the paid page still sends. Browser storage suppresses repeat page visits and Google receives the same transaction ID for destination deduplication. Network delivery, ad-blockers, cross-device behaviour and actual Ads diagnostic receipt are not proven by a local test. This implementation requires the buyer to return to the paid order page; server-side/offline conversion recovery is not configured.

**Verified automated:** full suite `php artisan test` — 64 tests, 334 assertions passed. Includes valid XML, exact KES price across feed/page/schema/cart/checkout, initially sold-out exclusion, sold-out retention, immediate quote-only removal, stale review rejection, GTIN checks, sale transitions, token protection, duplicate IDs, conflicting purchase copy and variant URL selection. Payment callback tests use mocked gateway responses, not an actual payment.

After the full run, an additional long-SKU/ID-retention regression was added; the final MerchantFeedTest run passed 10 tests and 57 assertions, including preservation of an exported ID after an internal SKU change.

Rendered paid-order JavaScript is executed with Node's VM: no event before consent; one Ads conversion and one GA4 purchase after consent; actual test-order total KES 2,469.12 and transaction ID; repeated consent and reload do not duplicate. Unpaid-order and Ads-only consent rendering are also tested. This is not Google Ads account verification.

| Main-category sample | SKU | Local verification |
| --- | --- | --- |
| Networking | TPLINK-TL-SG108 | Quote-only/no price; excluded |
| Structured cabling | 6U-DEEP-DATA-CABINET-600MM-BY-450MM | Quote-only/no price; excluded |
| Fibre | ADSS-J-HOOK-SUSPENSION-CLAMP-HC-10-15HC-15-20 | Quote-only/no price; excluded |
| Security | DAHUA-IPC-HFW1230S1-S5 | Quote-only/no price; excluded |
| IP telephony | YEALINK-SIP-T31P | Quote-only/no price; excluded |

In-stock, exported-out-of-stock and genuine variant purchase cases are covered by isolated synthetic test records because the local catalogue has none. Actual eligible samples in every main category, image/URL HTTP status and crawlability, hosted staging mobile checkout/payment, actual Ads test-order receipt, account configuration and production approval remain **pending**.
