<?php

/*
| Public-site strings added with the launch-readiness pass: header/footer
| utilities, the "How we verify" block, the SME programme page and the
| template strings of the formerly English-only public views. Other locales
| fall back to this file. CMS-driven page content (legal text, About prose)
| is database content and is NOT translated here.
*/

return [

    'header' => [
        'whatsapp' => 'WhatsApp',
        'whatsapp_aria' => 'Chat with us on WhatsApp',
        'language' => 'Language',
        'more_languages' => 'More',
        'switch_to' => 'Switch language to :language',
    ],

    'nav' => [
        'how_we_verify' => 'How we verify',
        'sme_programme' => 'SME programme',
    ],

    'verify_block' => [
        'heading' => 'How we verify suppliers',
        'intro' => 'A supplier can earn a verification badge once our compliance team has reviewed the documents it submits.',
        'step_1' => 'Business registration documents reviewed by our compliance team',
        'step_2' => 'Export permits and phytosanitary certificates on file',
        'step_3' => 'Badges include issue date, valid-until date, and a due-diligence reminder',
        'step_4' => 'Expired or withdrawn evidence results in badge revocation',
        'read_more' => 'Read our verification standard',
        'disclaimer' => 'Documents are reviewed by Cameroon Timber Hub based on information submitted by companies. Buyers should conduct final due diligence before any transaction.',
    ],

    'stats' => [
        'suppliers' => 'Suppliers with a verification badge',
        'products' => 'Products publicly listed',
        'species' => 'Timber species catalogued',
        'aria' => 'Cameroon Timber Hub in numbers',
    ],

    'landing' => [
        'eyebrow' => 'B2B timber platform',
        'request_quote' => 'Request a quote',
        'browse_directory' => 'Browse directory',
        'exporters_heading' => 'Verified timber exporters from Cameroon',
        'view_all' => 'View all',
        'none_found' => 'No verified exporters found. Check back soon.',
    ],

    'legal' => [
        'eyebrow' => 'Legal',
        'last_updated' => 'Last updated :date',
        'toc_label' => 'Table of contents',
        'on_this_page' => 'On this page',
        'questions' => 'Questions? Contact us',
    ],

    'static' => [
        'browse_exporters' => 'Browse verified exporters',
        'request_quote' => 'Request a quote',
    ],

    'exporter_species' => [
        'title' => ':species exporters from Cameroon — verified suppliers',
        'description' => 'Find verified Cameroon :species timber exporters. :extra',
        'description_default' => 'Connect directly with suppliers and request a quote.',
        'breadcrumb' => 'Exporters',
        'h1' => 'Verified :species exporters from Cameroon',
        'intro' => 'Connect directly with verified Cameroonian timber companies that supply :species',
        'intro_review' => "All listed companies have passed Cameroon Timber Hub's document review process.",
        'request_quote' => 'Request a quote',
        'about_species' => 'About :species',
        'count' => '{0} No verified exporters of :species found|{1} :count verified exporter of :species found|[2,*] :count verified exporters of :species found',
        'dont_see' => "Don't see what you need?",
        'dont_see_body' => 'Submit an RFQ and our team will match you with the right verified exporter — including companies not yet listed.',
        'submit_request' => 'Submit a request',
    ],

    'species_index' => [
        'title' => 'Timber Species Directory — Cameroon hardwoods and softwoods',
        'description' => 'Explore timber species available in Cameroon — Sapele, Iroko, Ayous, Tali, Padouk and more. Filter by category, properties, application and origin region.',
    ],

    'product_verify' => [
        'title' => 'Verify listing — :name',
        'description' => 'Verify a Cameroon Timber Hub marketplace listing.',
        'eyebrow' => 'Listing verification',
        'species' => 'Species',
        'not_catalogued' => 'Not catalogued',
        'supplier' => 'Verified supplier',
        'stage' => 'Verification stage',
        'in_progress' => ' (in progress)',
        'documents' => 'Documents',
        'status_expired' => 'expired',
        'status_verified' => 'verified',
        'status_pending' => 'pending review',
        'certificate' => 'Certificate',
        'scan' => 'Scan to reopen this page',
        'barcode_alt' => 'Barcode: :id',
        'something_wrong' => 'Something look wrong?',
        'report' => 'Report a concern',
        'report_subject' => 'Concern about listing :id',
    ],

    'company' => [
        'export_markets' => 'Export markets',
        'countries_count' => '{1} :count country|[2,*] :count countries',
    ],

    'mobile_app' => [
        'title' => 'Buyer App — Cameroon Timber Hub',
        'description' => 'Browse the timber catalogue, look up species and suppliers, and post a request for quote from your phone. The Cameroon Timber Hub buyer app is in development — leave your email to hear when it ships.',
        'home' => 'Home',
        'crumb' => 'Mobile App',
        'eyebrow' => 'Cameroon Timber Hub',
        'hero_title' => 'The buyer app is in development',
        'hero_text' => "Browse the catalogue, look up species and suppliers, post a request for quote and respond to the quotations you receive — all from your phone. Leave your email and we'll tell you the moment it ships.",
        'download_heading' => 'Download the app',
        'version' => 'Version :version',
        'download_apk' => 'Download APK',
        'google_play' => 'Google Play',
        'app_store' => 'App Store',
        'notify_heading' => 'Get notified when it launches',
        'notify_sub' => 'No spam — one email, the day the app ships.',
        'notify_thanks' => "Thanks — we'll email you the moment the app is available.",
        'notify_error' => "We couldn't save that address. Please correct the field below.",
        'honeypot' => 'Leave this field empty',
        'email_label' => 'Email address',
        'email_placeholder' => 'you@company.com',
        'notify_button' => 'Notify me',
        'platform' => 'Platform',
        'platform_any' => 'Either platform',
        'screens_heading' => 'What it looks like',
        'features_heading' => 'What it does',
        'funnel_heading' => "Buying now? You don't have to wait for the app.",
        'funnel_text' => 'Everything above already works on the website — browse the catalogue and post a request for quote today.',
        'request_quote' => 'Request a quote',
        'browse_suppliers' => 'Browse suppliers',
        'screen_marketplace_title' => 'Marketplace',
        'screen_marketplace_caption' => 'Search the catalogue, filter by species and product type, and scroll results endlessly.',
        'screen_marketplace_alt' => 'The marketplace screen: a search field, species and product-type filters, and a list of timber listings with price, MOQ and supplier.',
        'screen_product_title' => 'Product detail',
        'screen_product_caption' => 'Gallery, price and minimum order quantity, dimensions, specifications and the supplier behind the listing.',
        'screen_product_alt' => 'A product detail screen for Iroko sawn timber showing an image gallery, FOB price, minimum order quantity and a specifications table.',
        'screen_species_title' => 'Species directory',
        'screen_species_caption' => 'Every species with its Cameroon classification — category, CITES listing and log-export status.',
        'screen_species_alt' => 'The timber species directory: a searchable list of species with grain photographs, category and weight class.',
        'screen_suppliers_title' => 'Suppliers',
        'screen_suppliers_caption' => 'Browse verified suppliers and open a trading profile: species handled, export markets, certifications.',
        'screen_suppliers_alt' => 'The supplier directory: cards for verified Cameroonian timber suppliers with location, product categories and response rate.',
        'feature_browse_title' => 'Browse the whole catalogue',
        'feature_browse_text' => 'The same listings as the website — searchable, filtered by species and product type, with infinite scroll and pull-to-refresh.',
        'feature_listing_title' => 'Read a listing properly',
        'feature_listing_text' => 'Photo gallery, FOB price, minimum order quantity, dimensions and the full specification table, plus a link straight to the supplier.',
        'feature_species_title' => 'Look up a species',
        'feature_species_text' => 'The full species directory with Cameroon classification: category, CITES appendix and the log-export status that decides what may leave the country.',
        'feature_supplier_title' => 'Check a supplier',
        'feature_supplier_text' => 'Trading profile, species handled, export markets and certifications — the same verification signals the web directory shows.',
        'feature_rfq_title' => 'Post a request for quote',
        'feature_rfq_text' => 'Species, quantity, form, grade, dimensions, moisture, incoterm, destination and target price, submitted from your phone.',
        'feature_quotes_title' => 'Read and answer quotes',
        'feature_quotes_text' => 'Track your RFQs, open the quotes suppliers send back, and accept or decline a quotation with a confirmation step.',
    ],

    'sme' => [
        'title' => 'Sell your timber — programme for Cameroonian SMEs',
        'description' => 'Small and medium timber businesses in Cameroon can present their company, have their documents reviewed and receive quote requests from buyers on Cameroon Timber Hub.',
        'eyebrow' => 'For Cameroonian timber SMEs',
        'h1' => 'Sell your timber to more buyers',
        'intro' => 'Cameroon Timber Hub is a B2B marketplace where small and medium timber businesses can present their company, have their documents reviewed and receive quote requests from buyers in Cameroon and abroad.',
        'cta_register' => 'Create a supplier account',
        'cta_contact' => 'Contact us',
        'benefits_heading' => 'What you get',
        'benefit_1_title' => 'A public company profile',
        'benefit_1_text' => 'Present your company, species, products and contacts on a profile that buyers can find through search and the supplier directory.',
        'benefit_1_free' => 'A free plan with a basic listing is available.',
        'benefit_2_title' => 'Document review and badge',
        'benefit_2_text' => 'Upload your business registration, export permits and legality documents. Our compliance team reviews them, and approved submissions receive a verification badge with an issue date and an expiry date.',
        'benefit_3_title' => 'Quote requests from buyers',
        'benefit_3_text' => 'Buyers send requests for quote through the platform and you answer with your own prices and terms.',
        'steps_heading' => 'How to join',
        'step_1_title' => 'Register as a supplier',
        'step_1_text' => 'Create an account and choose the supplier option.',
        'step_2_title' => 'Complete your company profile',
        'step_2_text' => 'Add your company details, the species you work with, your products and your contacts.',
        'step_3_title' => 'Upload documents for review',
        'step_3_text' => 'Submit your business registration, export permits and legality evidence for review.',
        'step_4_title' => 'Receive quote requests',
        'step_4_text' => 'Buyers who find your profile can send you requests for quote, and you reply directly.',
        'help_heading' => 'Need help getting started?',
        'help_text' => 'Call us or message us on WhatsApp.',
        'app_link' => 'Get the mobile app',
        'verification_link' => 'How we verify',
        'pricing_link' => 'See plans and pricing',
        'note' => 'This programme is run by Cameroon Timber Hub. A verification badge reflects a review of the documents you submit; it is not a guarantee of a company or its products.',
    ],

    'pricing' => [
        'tab_buy' => 'Buyer',
        'tab_sell' => 'Supplier',
        'tab_export' => 'Exporter',
        'tab_more' => 'More',
        'payment_note' => 'Payment methods available: :gateways.',
    ],

];
