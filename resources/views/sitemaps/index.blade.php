<?xml version="1.0" encoding="UTF-8"?>
<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
@foreach ($sitemaps as $sitemap)
    @continue(!app(\App\Services\MarketplaceFeatureService::class)->allowsPath(parse_url($sitemap['loc'], PHP_URL_PATH) ?: '/'))
    <sitemap>
        <loc>{{ $sitemap['loc'] }}</loc>
        @if ($sitemap['lastmod'])
            <lastmod>{{ $sitemap['lastmod'] }}</lastmod>
        @endif
    </sitemap>
@endforeach
</sitemapindex>
