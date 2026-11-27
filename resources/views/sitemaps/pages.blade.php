<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
    <url>
        <loc>{{ route('home') }}</loc>
        <changefreq>daily</changefreq>
        <priority>1.0</priority>
    </url>
    @if(app(\App\Services\MarketplaceFeatureService::class)->enabled('store'))
    <url>
        <loc>{{ route('images.index') }}</loc>
        <changefreq>daily</changefreq>
        <priority>0.9</priority>
    </url>
    @endif
    @if(app(\App\Services\MarketplaceFeatureService::class)->enabled('blog'))
    <url>
        <loc>{{ route('blog.index') }}</loc>
        <changefreq>daily</changefreq>
        <priority>0.9</priority>
    </url>
    @endif
@if(app(\App\Services\MarketplaceFeatureService::class)->enabled('store'))
@foreach ($collections as $collection)
    <url>
        <loc>{{ route('collections.show', $collection->slug) }}</loc>
        <lastmod>{{ $collection->updated_at?->toAtomString() }}</lastmod>
        <changefreq>weekly</changefreq>
        <priority>0.8</priority>
    </url>
@endforeach
@endif
</urlset>
