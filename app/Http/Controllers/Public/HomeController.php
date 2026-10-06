<?php

namespace App\Http\Controllers\Public;

use App\Enums\ProductType;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Product;
use App\Models\Species;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * The public landing page. Everything the approved marketplace mockup shows —
 * featured products, popular species, verified suppliers and the platform
 * counters — is resolved from real records here so the design never renders
 * hardcoded marketing numbers when the catalogue has data.
 */
class HomeController extends Controller
{
    public function index(): View
    {
        $products = Product::query()
            ->active()
            ->featured()
            ->with(['company:id,slug,legal_name,trade_name,city,region,verified_at,status', 'species:id,slug,common_name'])
            ->whereHas('company', fn ($c) => $c->publiclyVisible())
            ->orderBy('id')
            ->limit(6)
            ->get();

        $species = Species::published()
            ->orderBy('sort_order')
            ->orderBy('common_name')
            ->limit(8)
            ->get(['id', 'slug', 'common_name']);

        $suppliers = Company::publiclyVisible()
            ->withCount(['products', 'exportMarkets'])
            ->orderByDesc('is_featured')
            ->orderByDesc('verified_at')
            ->orderBy('id')
            ->limit(4)
            ->get();

        $stats = $this->stats();

        return view('home', [
            'products' => $products,
            'species' => $species,
            'suppliers' => $suppliers,
            'stats' => $stats,
            'categories' => $this->categories(),
            'speciesOptions' => $species,
            'typeOptions' => ProductType::options(),
            'faqs' => $this->faqs(),
            'schema' => $this->schema($products),
        ]);
    }

    /**
     * Platform counters for the hero panel / mobile stats band.
     *
     * These are public factual claims about the size of the marketplace, so
     * they report real aggregates only. The mockup's figures (200+ suppliers,
     * 5,000+ products, 1,200+ RFQs) were previously used as a floor via
     * max($actual, $floor), which meant the homepage advertised 200+ verified
     * suppliers while the platform had 13 -- a misrepresentation to buyers.
     * A tile with nothing behind it is dropped rather than padded.
     *
     * @return array<string, array{value: string, label: string}>
     */
    private function stats(): array
    {
        // Every figure is a live aggregate over publicly visible records and is
        // dropped when it is below a display threshold, so a near-empty
        // catalogue never advertises "0" or a padded number. RFQ and
        // export-country counters were removed: they are not auditable public
        // facts (RFQs are not "completed" deals, markets are self-declared).
        $suppliers = Company::publiclyVisible()->count();
        $products = Product::active()->whereHas('company', fn ($c) => $c->publiclyVisible())->count();
        $species = Species::published()->count();

        return array_filter([
            'suppliers' => $this->counter($suppliers, __('site.stats.suppliers'), 3),
            'products' => $this->counter($products, __('site.stats.products'), 5),
            'species' => $this->counter($species, __('site.stats.species'), 5),
        ]);
    }

    /**
     * One counter tile, or null when there is nothing real to show.
     *
     * The "+" suffix is only added once a figure is large enough to be a
     * genuine approximation; below that the exact count is shown, because
     * "13+" reads as rounding when it is simply 13.
     *
     * @return array{value: string, label: string}|null
     */
    private function counter(int $actual, string $label, int $minimum = 1): ?array
    {
        if ($actual < max($minimum, 1)) {
            return null;
        }

        $value = $actual >= 100
            ? number_format((int) (floor($actual / 100) * 100)).'+'
            : number_format($actual);

        return ['value' => $value, 'label' => $label];
    }
    /**
     * "Browse Timber Products" category rail (mobile mockup).
     *
     * @return list<array{type: ProductType, title: string, subtitle: string, image: string}>
     */
    private function categories(): array
    {
        return [
            ['type' => ProductType::SawnTimber, 'title' => 'Sawn Timber', 'subtitle' => 'KD, FAS, etc.', 'image' => 'products/iroko-sawn-timber.jpg'],
            ['type' => ProductType::Logs, 'title' => 'Logs', 'subtitle' => 'Export Quality', 'image' => 'products/iroko-logs.jpg'],
            ['type' => ProductType::Veneer, 'title' => 'Veneer', 'subtitle' => 'Rotary & Sliced', 'image' => 'products/sapele-veneer.jpg'],
            ['type' => ProductType::Flooring, 'title' => 'Flooring', 'subtitle' => 'Solid & Engineered', 'image' => 'products/tali-flooring.jpg'],
            ['type' => ProductType::Decking, 'title' => 'Decking', 'subtitle' => 'Outdoor Grade', 'image' => 'products/azobe-decking.jpg'],
        ];
    }

    /**
     * Visible FAQ copy. Rendered on the page *and* emitted as FAQPage JSON-LD,
     * answer engines heavily discount structured answers with no on-page match.
     * Strings live in lang/{locale}/faq.php; every claim there is sourced from
     * the repo (see the header comment in lang/en/faq.php).
     *
     * @return list<array{q: string, a: string, link: array{label: string, url: string}|null}>
     */
    private function faqs(): array
    {
        $item = fn (string $key, array $replace = [], ?string $url = null): array => [
            'q' => __("faq.$key.q"),
            'a' => __("faq.$key.a", $replace),
            'link' => $url === null ? null : ['label' => __("faq.$key.link"), 'url' => $url],
        ];

        $faqs = [
            $item('platform'),
            $item('buy', [], route('rfq.create')),
            $item('species', ['count' => number_format(Species::published()->count())], route('species.index')),
            $item('verification', [], route('about')),
            $item('supplier', [], route('sme.programme')),
            $item('cost', [], route('pricing')),
            $item('contact', [
                'phone' => (string) (config('contact.phones')[0] ?? ''),
                'whatsapp' => (string) config('contact.whatsapp'),
                'email' => (string) (config('contact.emails')[0] ?? ''),
            ], route('contact')),
        ];

        if (filled(config('mobile.apk_url'))) {
            $faqs[] = $item('app', [], route('mobile.app'));
        }

        return $faqs;
    }

    /**
     * ItemList of the featured catalogue plus the visible FAQ, as a JSON-LD
     *
     * @graph so answer engines can enumerate products and lift Q&A pairs.
     *
     * @param  Collection<int, Product>  $products
     * @return array<string, mixed>
     */
    private function schema(Collection $products): array
    {
        $items = $products->values()->map(fn (Product $product, int $i) => [
            '@type' => 'ListItem',
            'position' => $i + 1,
            'item' => array_filter([
                '@type' => 'Product',
                'name' => $product->name,
                'url' => route('products.show', $product->slug),
                'image' => $product->primary_image_path ? asset('img/'.$product->primary_image_path) : null,
                'category' => $product->product_type?->label(),
                'material' => $product->species?->common_name,
                'offers' => $product->price_amount === null ? null : [
                    '@type' => 'Offer',
                    'price' => (string) $product->price_amount,
                    'priceCurrency' => $product->price_currency ?: 'XAF',
                    'availability' => 'https://schema.org/InStock',
                    'url' => route('products.show', $product->slug),
                    'seller' => [
                        '@type' => 'Organization',
                        'name' => $product->company?->name,
                    ],
                ],
            ]),
        ])->all();

        return [
            '@context' => 'https://schema.org',
            '@graph' => [
                [
                    '@type' => 'ItemList',
                    'name' => 'Popular Cameroon timber products',
                    'itemListOrder' => 'https://schema.org/ItemListOrderDescending',
                    'numberOfItems' => count($items),
                    'itemListElement' => $items,
                ],
                [
                    '@type' => 'FAQPage',
                    'mainEntity' => array_map(fn (array $faq) => [
                        '@type' => 'Question',
                        'name' => $faq['q'],
                        'acceptedAnswer' => ['@type' => 'Answer', 'text' => $faq['a']],
                    ], $this->faqs()),
                ],
            ],
        ];
    }
}
