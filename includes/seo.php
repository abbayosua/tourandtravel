<?php
/**
 * SEO helpers — meta description, Open Graph, canonical, JSON-LD.
 * Pemakaian di header: seoHead($metaDesc, $ogImage, $jsonLd)
 */
function seoCanonical(): string {
    $uri = $_SERVER['REQUEST_URI'] ?? '/';
    // On localhost, REQUEST_URI already includes subdirectory — don't double it
    if (str_contains($_SERVER['HTTP_HOST'] ?? '', 'localhost')) {
        return 'http://localhost' . $uri;
    }
    return BASE_URL . $uri;
}

function seoHead(?string $metaDesc = null, ?string $ogImage = null, ?array $jsonLd = null): void {
    $desc = $metaDesc ?: brandText(t('TourAndTravel — paket tour, hotel, tiket pesawat, dan aktivitas wisata terbaik dengan harga transparan.'));
    $canon = seoCanonical();
    $ogImg = $ogImage ?: (function_exists('siteOgImageUrl') && siteOgImageUrl() !== '' ? siteOgImageUrl() : BASE_URL . '/assets/img/og-default.jpg');
    echo '<meta name="description" content="' . e(mb_substr($desc, 0, 160)) . '">' . "\n";
    echo '<link rel="canonical" href="' . e($canon) . '">' . "\n";
    // hreflang alternates per bahasa yang didukung (query ?lang= per varian)
    $uri = $_SERVER['REQUEST_URI'] ?? '/';
    foreach (getSupportedLanguages() as $langCode => $langMeta) {
        $altUrl = (str_contains($_SERVER['HTTP_HOST'] ?? '', 'localhost') ? 'http://localhost' : BASE_URL)
            . $uri . (str_contains($uri, '?') ? '&' : '?') . 'lang=' . $langCode;
        echo '<link rel="alternate" hreflang="' . e($langMeta['locale']) . '" href="' . e($altUrl) . '">' . "\n";
    }
    echo '<meta property="og:type" content="website">' . "\n";
    echo '<meta property="og:title" content="' . e($pageTitle ?? siteName()) . '">' . "\n";
    echo '<meta property="og:description" content="' . e(mb_substr($desc, 0, 160)) . '">' . "\n";
    echo '<meta property="og:image" content="' . e($ogImg) . '">' . "\n";
    echo '<meta property="og:url" content="' . e($canon) . '">' . "\n";
    if ($jsonLd) {
        echo '<script type="application/ld+json">' . json_encode($jsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . '</script>' . "\n";
    }
}

function seoOrganization(): array {
    return [
        '@context' => 'https://schema.org',
        '@type' => 'TravelAgency',
        'name' => siteName(),
        'url' => BASE_URL,
    ];
}

function seoTour(array $tour): array {
    $schema = [
        '@context' => 'https://schema.org',
        '@type' => 'TouristTrip',
        'name' => tContent($tour, 'title'),
        'description' => mb_substr((string)tContent($tour, 'description'), 0, 300),
        'url' => BASE_URL . '/tour-detail.php?slug=' . $tour['slug'],
        'image' => getTourImage($tour, 'medium'),
        'offers' => [
            '@type' => 'Offer',
            'price' => (float)$tour['price'],
            'priceCurrency' => $tour['price_currency'] ?? 'IDR',
            'availability' => 'https://schema.org/InStock',
            'url' => BASE_URL . '/tour-detail.php?slug=' . $tour['slug'],
        ],
    ];

    // Rating hanya dari ulasan nyata (konsisten kartu/detail); tanpa ulasan = tanpa aggregateRating.
    $realR = function_exists('getRealRating') ? getRealRating((int)$tour['id']) : (float)($tour['rating'] ?? 0);
    $realC = function_exists('getReviewCount') ? getReviewCount((int)$tour['id']) : (int)($tour['total_reviews'] ?? 0);
    if ($realC > 0 && $realR > 0) {
        $schema['aggregateRating'] = [
            '@type' => 'AggregateRating',
            'ratingValue' => $realR,
            'reviewCount' => $realC,
            'bestRating' => 5,
        ];
    }

    // Add duration if available
    if (!empty($tour['duration_days'])) {
        $schema['timeRequired'] = 'P' . (int)$tour['duration_days'] . 'D';
    }

    // Add tourist type if available
    if (!empty($tour['tourist_type'])) {
        $schema['touristType'] = $tour['tourist_type'];
    }

    // Add available languages
    $langs = [];
    if (!empty($tour['content_language'])) $langs[] = $tour['content_language'];
    if (!empty($tour['available_languages'])) $langs = array_merge($langs, explode(',', $tour['available_languages']));
    if (!empty($langs)) {
        $schema['availableLanguage'] = array_values(array_unique($langs));
    }

    // Add includes if available
    if (!empty($tour['includes'])) {
        $schema['includes'] = array_map('trim', explode("\n", $tour['includes']));
    }

    return $schema;
}

function seoHotel(array $hotel): array {
    return [
        '@context' => 'https://schema.org',
        '@type' => 'Hotel',
        'name' => tContent($hotel, 'name'),
        'description' => mb_substr((string)tContent($hotel, 'description'), 0, 300),
        'url' => BASE_URL . '/hotel-detail.php?slug=' . $hotel['slug'],
        'starRating' => ['@type' => 'Rating', 'ratingValue' => (int)$hotel['star_rating']],
        'priceRange' => formatRupiah($hotel['price_per_night']),
    ];
}
