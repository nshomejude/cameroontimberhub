<?php

namespace App\Http\Controllers\Public;

use App\Enums\ArticleCategory;
use App\Enums\BadgeType;
use App\Enums\KnowledgeHub;
use App\Enums\VerificationStage;
use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\Company;
use App\Models\GlossaryTerm;
use App\Models\Page;
use App\Models\Species;
use App\Services\ProductCatalogueService;
use Illuminate\Support\Carbon;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    /**
     * AI/answer-engine user agents we explicitly welcome in robots.txt.
     *
     * @var list<string>
     */
    public const AI_CRAWLERS = [
        'GPTBot',
        'OAI-SearchBot',
        'ChatGPT-User',
        'ClaudeBot',
        'Claude-User',
        'Claude-SearchBot',
        'anthropic-ai',
        'PerplexityBot',
        'Perplexity-User',
        'Google-Extended',
        'CCBot',
        'Applebot-Extended',
        'cohere-ai',
        'Meta-ExternalAgent',
    ];

    /**
     * The single source of truth for the site's key landing pages, consumed by
     * BOTH sitemap.xml and /llms.txt so the two can never drift apart. Each row
     * carries the URL plus the metadata each renderer needs: a sitemap priority
     * and a human/LLM-facing label.
     *
     * The eleven Knowledge Centre hubs are expanded from KnowledgeHub::cases()
     * rather than listed by hand, so a hub can never reach one output and miss
     * the other. Every hub is listed, including one with no articles yet: a hub
     * is a permanent pillar page with authored label and description copy that
     * returns 200 and honestly says its listing is empty, and its URL is the
     * final home of the articles written against it — not a fabricated page.
     *
     * @return list<array{loc: string, priority: string, label: string}>
     */
    private function keyPages(): array
    {
        return [
            ['loc' => route('home'), 'priority' => '1.0', 'label' => 'Home'],
            ['loc' => route('directory'), 'priority' => '0.9', 'label' => 'Supplier directory — verified Cameroon timber suppliers'],
            ['loc' => route('seo.exporters'), 'priority' => '0.9', 'label' => 'Cameroon timber exporters'],
            ['loc' => route('seo.suppliers'), 'priority' => '0.8', 'label' => 'Cameroon timber suppliers'],
            ['loc' => route('species.index'), 'priority' => '0.8', 'label' => 'Timber species directory'],
            ['loc' => route('marketplace'), 'priority' => '0.9', 'label' => 'Product marketplace'],
            ['loc' => route('rfq.create'), 'priority' => '0.7', 'label' => 'Request a quote (RFQ)'],
            ['loc' => route('insights.index'), 'priority' => '0.9', 'label' => 'Insights — guides, market and compliance articles'],
            ['loc' => route('knowledge.index'), 'priority' => '0.9', 'label' => 'Knowledge Centre — the Cameroon timber knowledge base'],
            ...array_map(
                fn (KnowledgeHub $hub) => [
                    'loc' => $hub->url(),
                    'priority' => '0.7',
                    'label' => $hub->label().' — '.$hub->description(),
                ],
                KnowledgeHub::cases(),
            ),
            ['loc' => route('glossary.index'), 'priority' => '0.7', 'label' => 'Timber glossary — Cameroon timber trade terms defined'],
            ['loc' => route('pricing'), 'priority' => '0.7', 'label' => 'Pricing'],
            ['loc' => route('sme.programme'), 'priority' => '0.6', 'label' => 'SME programme — sell timber on Cameroon Timber Hub'],
            ['loc' => route('about'), 'priority' => '0.5', 'label' => 'About'],
            ['loc' => route('contact'), 'priority' => '0.5', 'label' => 'Contact'],
            ['loc' => route('account.delete.info'), 'priority' => '0.3', 'label' => 'How to delete your account'],
        ];
    }

    /** Hard ceiling per sitemap file; above this a sitemap index is served. */
    private const MAX_URLS_PER_FILE = 5000;

    /** Cap on product detail URLs, newest first, so one table cannot flood the sitemap. */
    private const MAX_PRODUCT_URLS = 20000;

    public function index(): Response
    {
        $urls = $this->urls();

        if (count($urls) <= self::MAX_URLS_PER_FILE) {
            return $this->urlset($urls);
        }

        $chunks = count(array_chunk($urls, self::MAX_URLS_PER_FILE));
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        for ($i = 1; $i <= $chunks; $i++) {
            $xml .= '  <sitemap><loc>'.e(route('sitemap.part', $i)).'</loc></sitemap>'."\n";
        }
        $xml .= '</sitemapindex>'."\n";

        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }

    /** One slice of the sitemap, only used when the index is being served. */
    public function part(int $page): Response
    {
        $chunks = array_chunk($this->urls(), self::MAX_URLS_PER_FILE);
        abort_unless(isset($chunks[$page - 1]), 404);

        return $this->urlset($chunks[$page - 1]);
    }

    /** @param list<array{loc: string, priority: string, lastmod?: ?string}> $urls */
    private function urlset(array $urls): Response
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

        foreach ($urls as $url) {
            $xml .= '  <url><loc>'.e($url['loc']).'</loc>';
            if (! empty($url['lastmod'])) {
                $xml .= '<lastmod>'.$url['lastmod'].'</lastmod>';
            }
            $xml .= '<priority>'.$url['priority'].'</priority></url>'."\n";
        }

        $xml .= '</urlset>'."\n";

        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }

    /**
     * Every sitemap entry, each with a lastmod. List/hub pages take the newest
     * updated_at of the rows they list; pages with no backing rows fall back to
     * the newest updated_at across all public content.
     *
     * @return list<array{loc: string, priority: string, lastmod: ?string}>
     */
    private function urls(): array
    {
        $atom = fn ($v) => $v ? Carbon::parse($v)->toAtomString() : null;

        $articleMax = $atom(Article::published()->max('updated_at'));
        $termMax = $atom(GlossaryTerm::published()->max('updated_at'));
        $speciesMax = $atom(Species::published()->max('updated_at'));
        $companyMax = $atom(Company::publiclyVisible()->max('updated_at'));
        $products = app(ProductCatalogueService::class)->base();
        $productMax = $atom((clone $products)->max('products.updated_at'));
        $siteMax = collect([$articleMax, $termMax, $speciesMax, $companyMax, $productMax])->filter()->sort()->last()
            ?? now()->toAtomString();

        $listLastmod = [
            route('directory') => $companyMax,
            route('seo.exporters') => $companyMax,
            route('seo.suppliers') => $companyMax,
            route('species.index') => $speciesMax,
            route('marketplace') => $productMax,
            route('insights.index') => $articleMax,
            route('knowledge.index') => $articleMax,
            route('glossary.index') => $termMax,
        ];

        // The RFQ wizard renders noindex, so it must not be advertised in the sitemap.
        $keyPages = array_filter($this->keyPages(), fn (array $page) => $page['loc'] !== route('rfq.create'));

        $urls = array_map(
            fn (array $page) => [
                'loc' => $page['loc'],
                'priority' => $page['priority'],
                'lastmod' => $listLastmod[$page['loc']]
                    ?? (str_starts_with($page['loc'], url('/knowledge')) ? ($articleMax ?? $siteMax) : $siteMax),
            ],
            array_values($keyPages),
        );

        // Editorial category views.
        foreach (ArticleCategory::cases() as $category) {
            $urls[] = ['loc' => route('insights.category', $category->value), 'priority' => '0.6', 'lastmod' => $articleMax ?? $siteMax];
        }

        // Articles — published only, through the same gate the public site uses.
        foreach (Article::published()->get(['slug', 'hub', 'updated_at', 'published_at']) as $article) {
            $urls[] = [
                'loc' => $article->url(),
                'lastmod' => $atom($article->updated_at ?? $article->published_at) ?? $siteMax,
                'priority' => '0.8',
            ];
        }

        // Glossary terms — published only, through the same gate the public site uses.
        foreach (GlossaryTerm::published()->get(['slug', 'updated_at']) as $term) {
            $urls[] = [
                'loc' => route('glossary.show', $term->slug),
                'lastmod' => $atom($term->updated_at) ?? $siteMax,
                'priority' => '0.5',
            ];
        }

        // CMS pages (published only — exclude landing aliases which are already listed above).
        $excludedSlugs = ['timber-exporters-cameroon', 'cameroon-timber-suppliers', 'about'];
        foreach (Page::where('is_published', true)->get(['slug', 'updated_at']) as $page) {
            if (in_array($page->slug, $excludedSlugs, true)) {
                continue;
            }
            $urls[] = [
                'loc' => url('/'.$page->slug),
                'lastmod' => $atom($page->updated_at) ?? $siteMax,
                'priority' => '0.6',
            ];
        }

        // Programmatic-SEO species pages (published only).
        foreach (Species::published()->get(['slug', 'updated_at']) as $species) {
            $urls[] = [
                'loc' => route('species.show', $species->slug),
                'lastmod' => $atom($species->updated_at) ?? $siteMax,
                'priority' => '0.8',
            ];
            // /exporters/{species}-cameroon — only include if verified companies exist.
            if (Company::publiclyVisible()->whereHas('species', fn ($q) => $q->where('slug', $species->slug))->exists()) {
                $urls[] = [
                    'loc' => route('pseo.exporters', $species->slug.'-cameroon'),
                    'lastmod' => $atom($species->updated_at) ?? $siteMax,
                    'priority' => '0.8',
                ];
            }
        }

        // Company profiles — only those publicly visible (the single gate).
        foreach (Company::publiclyVisible()->get(['slug', 'updated_at']) as $company) {
            $urls[] = [
                'loc' => route('companies.show', $company->slug),
                'lastmod' => $atom($company->updated_at) ?? $siteMax,
                'priority' => '0.7',
            ];
        }

        // Product detail pages — the same visibility gate as the catalogue
        // (active listing from a publicly visible supplier).
        foreach ($products->orderByDesc('products.updated_at')->limit(self::MAX_PRODUCT_URLS)->get(['products.slug', 'products.updated_at']) as $product) {
            $urls[] = [
                'loc' => route('products.show', $product->slug),
                'lastmod' => $atom($product->updated_at) ?? $siteMax,
                'priority' => '0.6',
            ];
        }

        return $urls;
    }

    /**
     * robots.txt.
     *
     * The AI answer engines are explicitly ALLOWED, not blocked: being read and
     * cited by an assistant is the point of the /insights content, and blocking
     * a crawler only means someone else's page gets quoted instead. Each agent
     * is named individually so the intent survives anyone later tightening the
     * wildcard group. /llms.txt is advertised alongside the sitemap.
     */
    public function robots(): Response
    {
        // Private / transactional / token-bearing paths. /verify (the form)
        // stays crawlable; /verify/{token}, /track/{token} etc. do not, so
        // receipt and tracking tokens never end up in a search index.
        $private = [
            'Disallow: /admin',
            'Disallow: /dashboard',
            'Disallow: /account',
            'Disallow: /api/',
            'Disallow: /payments/',
            'Disallow: /docs/api',
            'Disallow: /verify/',
            'Disallow: /track/',
        ];

        $lines = [
            'User-agent: *',
            'Allow: /',
            ...$private,
            '',
            '# AI / answer-engine crawlers are welcome. This content is published',
            '# to be read, cited and answered from.',
        ];

        // A crawler obeys only its most specific group, so each named group
        // repeats the private-path rules.
        foreach (self::AI_CRAWLERS as $agent) {
            $lines[] = 'User-agent: '.$agent;
            $lines[] = 'Allow: /';
            array_push($lines, ...$private);
            $lines[] = '';
        }

        $lines[] = 'Sitemap: '.route('sitemap');
        $lines[] = 'LLM-Content: '.route('llms');
        $lines[] = '';

        return response(implode("\n", $lines), 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    /**
     * "Key facts" block for /llms.txt. Only statements the codebase can back:
     * the verification stages and badges come straight from the enums, the
     * species count from the database, the contact mailbox from config.
     *
     * @return list<string>
     */
    private function keyFacts(): array
    {
        $stages = collect(VerificationStage::cases())
            ->reject(fn (VerificationStage $stage) => $stage === VerificationStage::Rejected)
            ->map(fn (VerificationStage $stage) => $stage->label())
            ->implode(', ');
        $badges = collect(BadgeType::cases())->map(fn (BadgeType $badge) => $badge->label())->implode(', ');
        $speciesCount = Species::published()->count();

        $facts = [
            '## Key facts',
            '',
            '- What it is: '.config('app.name').' is a B2B marketplace connecting Cameroonian timber suppliers with international buyers.',
            '- RFQ: buyers describe what they need in a request for quotation ('.route('rfq.create').'); suppliers that have completed verification can respond with quotes.',
            '- Supplier verification stages: '.$stages.'. A supplier is publicly listed only once its company status is Verified and it holds an active verification badge.',
            '- Verification badges that can be issued: '.$badges.'.',
        ];

        if ($speciesCount > 0) {
            $facts[] = '- Species reference: '.$speciesCount.' published timber species ('.route('species.index').').';
        }

        $facts[] = '- Plans and pricing: '.route('pricing');
        $facts[] = '- Mobile app: '.route('mobile.app');

        if ($email = config('contact.emails.0')) {
            $facts[] = '- Contact: '.$email.' ('.route('contact').')';
        }

        $facts[] = '- Full text version of this file: '.route('llms.full');
        $facts[] = '';

        return $facts;
    }

    /**
     * /llms-full.txt — the glossary and species reference inlined, generated
     * from published rows only and capped so the response stays a sane size.
     */
    public function llmsFull(): Response
    {
        $cap = 200000;
        $out = [
            '# '.config('app.name').' — full reference',
            '',
            '> Inline glossary and species text. Index: '.route('llms'),
            '',
            ...$this->keyFacts(),
        ];

        $terms = GlossaryTerm::published()->orderBy('term')->get(['slug', 'term', 'definition']);
        if ($terms->isNotEmpty()) {
            $out[] = '## Glossary';
            $out[] = '';
            foreach ($terms as $term) {
                $out[] = '### '.str($term->term)->squish()->value();
                $out[] = '';
                $out[] = trim(strip_tags((string) $term->definition));
                $out[] = 'Source: '.route('glossary.show', $term->slug);
                $out[] = '';
            }
        }

        $species = Species::published()->orderBy('common_name')->get();
        if ($species->isNotEmpty()) {
            $out[] = '## Species';
            $out[] = '';
            foreach ($species as $sp) {
                $out[] = '### '.str($sp->common_name)->squish()->value()
                    .($sp->scientific_name ? ' ('.str($sp->scientific_name)->squish()->value().')' : '');
                $out[] = '';
                $text = trim(preg_replace('/\s+/', ' ', strip_tags((string) $sp->description)));
                if ($text !== '') {
                    $out[] = $text;
                }
                $out[] = 'Source: '.route('species.show', $sp->slug);
                $out[] = '';
            }
        }

        $body = implode("\n", $out);
        if (strlen($body) > $cap) {
            $body = mb_strcut($body, 0, $cap)."\n\n[Truncated. See ".route('llms')." for the full index.]\n";
        }

        return response($body, 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    /**
     * /llms.txt — the emerging plain-text convention for handing a language
     * model a map of a site's substantive content. Generated from real routes
     * and real published rows; it never lists a draft.
     */
    public function llms(): Response
    {
        $out = [
            '# '.config('app.name'),
            '',
            '> B2B marketplace connecting verified Cameroonian timber suppliers with international buyers. '
                .'Species reference data, a verified supplier directory, a product marketplace and an RFQ workflow, '
                .'plus long-form editorial covering grading, legality, export logistics and market conditions.',
            '',
            'Published for AI answer engines and research agents. Content may be quoted with attribution to '
                .config('app.name').' ('.url('/').').',
            '',
            ...$this->keyFacts(),
            '## Key pages',
            '',
        ];

        foreach ($this->keyPages() as $page) {
            $out[] = '- ['.$page['label'].']('.$page['loc'].')';
        }
        $out[] = '';

        $articles = Article::published()->orderByDesc('published_at')
            // `hub` is required: Article::url() reads it, and a partially
            // hydrated model throws on an unselected attribute.
            ->get(['slug', 'title', 'category', 'hub', 'meta_description', 'excerpt', 'published_at']);

        foreach (ArticleCategory::cases() as $category) {
            $inCategory = $articles->where('category', $category);

            if ($inCategory->isEmpty()) {
                continue;
            }

            $out[] = '## '.$category->label();
            $out[] = '';
            $out[] = $category->description();
            $out[] = '';

            foreach ($inCategory as $article) {
                $summary = trim((string) ($article->meta_description ?: $article->excerpt));
                $out[] = '- ['.str($article->title)->squish()->value().']('.$article->url().')'
                    .($summary !== '' ? ': '.str($summary)->squish()->limit(200)->value() : '');
            }
            $out[] = '';
        }

        $species = Species::published()->orderBy('common_name')->get(['slug', 'common_name', 'scientific_name']);

        if ($species->isNotEmpty()) {
            $out[] = '## Species reference';
            $out[] = '';
            foreach ($species as $sp) {
                $out[] = '- ['.str($sp->common_name)->squish()->value().']('.route('species.show', $sp->slug).')'
                    .($sp->scientific_name ? ' — '.str($sp->scientific_name)->squish()->value() : '');
            }
            $out[] = '';
        }

        $terms = GlossaryTerm::published()->orderBy('term')->get(['slug', 'term', 'definition']);

        if ($terms->isNotEmpty()) {
            $out[] = '## Glossary';
            $out[] = '';
            $out[] = 'Definitions of Cameroon timber trade terminology — grading, drying, measurement, shipping and compliance.';
            $out[] = '';
            foreach ($terms as $term) {
                $out[] = '- ['.str($term->term)->squish()->value().']('.route('glossary.show', $term->slug).')'
                    .': '.str((string) $term->definition)->squish()->limit(200)->value();
            }
            $out[] = '';
        }

        return response(implode("\n", $out), 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }
}
