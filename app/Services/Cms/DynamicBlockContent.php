<?php

namespace App\Services\Cms;

use App\Enums\AssetFileRole;
use App\Models\Asset;
use App\Models\AssetFile;
use App\Models\BlogPost;
use App\Models\Collection;
use App\Services\AssetMediaPresentationService;
use App\Services\AssetPresentationService;

class DynamicBlockContent
{
    public function __construct(
        private readonly BlockRegistry $registry,
        private readonly AssetMediaPresentationService $media,
        private readonly AssetPresentationService $presentation,
    ) {}

    /** Public-safe card data; never persist this in a layout revision. */
    public function items(string $type, int $limit = 24): array
    {
        if (! $this->registry->available($type)) {
            return [];
        }
        $limit = max(1, min(24, $limit));

        return match ($type) {
            'featured_products' => Asset::query()->discoverable()
                ->where('is_featured', true)->with('activeFiles')
                ->orderBy('sort_order')->orderByDesc('id')->limit($limit)->get()
                ->map(fn (Asset $asset) => [
                    'id' => $asset->id, 'title' => $asset->title,
                    'url' => route('assets.show', ['asset' => $asset->slug]),
                    'image_url' => $this->assetImage($asset),
                ])->all(),
            'featured_collections' => Collection::query()->where('is_active', true)
                ->orderBy('sort_order')->orderBy('name')->orderBy('id')->limit($limit)->get()
                ->map(fn (Collection $collection) => [
                    'id' => $collection->id, 'title' => $collection->name,
                    'url' => route('collections.show', ['collection' => $collection->slug]),
                    'image_url' => $collection->cover_image_url,
                ])->all(),
            'latest_articles' => BlogPost::query()->published()
                ->orderByDesc('published_at')->orderByDesc('id')->limit($limit)->get()
                ->map(fn (BlogPost $article) => [
                    'id' => $article->id, 'title' => $article->title,
                    'url' => route('blog.show', $article),
                    'image_url' => $article->featured_image_url ?? $article->header_image_url ?? $article->icon_image_url,
                ])->all(),
            default => [],
        };
    }

    public function statistics(): array
    {
        if (! $this->registry->available('statistics')) return [];
        return [
            'images' => \App\Models\Image::query()->where('is_active', true)->count(),
            'collections' => $this->registry->available('featured_collections') ? Collection::query()->where('is_active', true)->count() : null,
            'articles' => BlogPost::query()->published()->count(),
            'downloads' => (int) \App\Models\Image::query()->where('is_active', true)->sum('downloads_count'),
        ];
    }

    public function previewCatalog(): array
    {
        $result = [];
        foreach (['featured_products', 'featured_collections', 'latest_articles'] as $type) {
            if ($this->registry->available($type)) {
                $result[$type] = $this->items($type);
            }
        }
        return $result;
    }

    private function assetImage(Asset $asset): ?string
    {
        $image = $this->presentation->marketplaceUrl($asset, true);
        if ($image) {
            return $image;
        }
        // Do not use downloadable originals as CMS card images.
        $file = $asset->activeFiles->first(fn (AssetFile $file) =>
            in_array($file->role, [AssetFileRole::Thumbnail, AssetFileRole::Icon, AssetFileRole::Poster, AssetFileRole::Preview], true)
            && ! $file->is_downloadable && $this->media->previewKind($file) === 'image');

        return $file ? $this->media->url($asset, $file) : null;
    }
}
