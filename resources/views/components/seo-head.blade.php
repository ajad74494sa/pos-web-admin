@php
    $seoNoindex = $noindex ?? true;
    $seoTitle = $seoNoindex
        ? config('app.name', 'POS')
        : ($title ?? trim($__env->yieldContent('title')));
    $seoDescription = $description ?? '';
    if (!$seoNoindex && request()->path() === '/' && trim((string) $seoDescription) === '') {
        $seoDescription = 'Kheyal POS (KR Soft POS) helps businesses manage sales, inventory, and daily operations in one place.';
    }
    $seoPath = '/' . ltrim(request()->path(), '/');
    $seoRootUrl = rtrim(config('app.url', 'https://pos.kheyalcafe.com'), '/') . '/';
    $seoBaseUrl = rtrim(config('app.url', 'https://pos.kheyalcafe.com'), '/') . $seoPath;
    $seoCanonical = $seoNoindex ? $seoRootUrl : ($canonical ?? $seoBaseUrl);
    $seoLang = in_array($lang ?? app()->getLocale(), ['ar', 'en'], true)
        ? ($lang ?? app()->getLocale())
        : 'en';
@endphp
<title>{{ $seoTitle ?: config('app.name', 'POS') }}</title>
@if ($seoDescription !== '')
    <meta name="description" content="{{ $seoDescription }}">
@endif
<meta name="robots" content="{{ $seoNoindex ? 'noindex, nofollow, noarchive' : 'index, follow' }}">
<link rel="canonical" href="{{ $seoCanonical }}">
@unless ($seoNoindex)
    <meta property="og:type" content="website">
    <meta property="og:locale" content="{{ $seoLang === 'ar' ? 'ar_SA' : 'en_SA' }}">
    <meta property="og:title" content="{{ $seoTitle }}">
    @if ($seoDescription !== '')
        <meta property="og:description" content="{{ $seoDescription }}">
    @endif
    <meta property="og:url" content="{{ $seoCanonical }}">
    @if (!empty($ogImage))
        <meta property="og:image" content="{{ $ogImage }}">
    @endif
    <meta name="twitter:card" content="{{ empty($ogImage) ? 'summary' : 'summary_large_image' }}">
    <meta name="twitter:title" content="{{ $seoTitle }}">
    @if ($seoDescription !== '')
        <meta name="twitter:description" content="{{ $seoDescription }}">
    @endif
    @if (!empty($ogImage))
        <meta name="twitter:image" content="{{ $ogImage }}">
    @endif
    <link rel="alternate" hreflang="ar-SA" href="{{ $seoBaseUrl }}?lang=ar">
    <link rel="alternate" hreflang="en-SA" href="{{ $seoBaseUrl }}?lang=en">
    <link rel="alternate" hreflang="x-default" href="{{ $seoCanonical }}">
    @if (!empty($cafeStructuredData))
        @php
            $cafeData = [
                '@context' => 'https://schema.org',
                '@type' => 'CafeOrCoffeeShop',
                'name' => 'Kheyal Cafe | مقهى خيال الحقو',
                'alternateName' => 'مقهى خيال الحقو',
                'url' => 'https://kheyalcafe.com',
                'address' => [
                    '@type' => 'PostalAddress',
                    'addressLocality' => 'Al Haqu',
                    'addressRegion' => 'Jizan',
                    'addressCountry' => 'SA',
                ],
                'amenityFeature' => [
                    '@type' => 'LocationFeatureSpecification',
                    'name' => 'Private seating for women',
                    'value' => true,
                ],
            ];
        @endphp
        <script type="application/ld+json">@json($cafeData)</script>
    @endif
@endunless
