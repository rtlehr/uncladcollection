<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AssetFileRole;
use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetFile;
use App\Services\AssetMediaPresentationService;
use App\Services\MarketplaceFeatureService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CmsMediaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['search' => ['nullable', 'string', 'max:200'], 'page' => ['nullable', 'integer', 'min:1']]);
        $rows = DB::table('cms_media')->when($data['search'] ?? null, fn ($q, $search) => $q->where('title', 'like', '%'.$search.'%'))->orderByDesc('id')->paginate(48);
        return response()->json(['images' => $rows->getCollection()->map(fn ($row) => $this->item($row))->values(), 'has_more' => $rows->hasMorePages()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240', 'dimensions:max_width=8000,max_height=8000'], 'title' => ['nullable', 'string', 'max:200']]);
        $file = $data['image'];
        $extension = match ($file->getMimeType()) { 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', default => null };
        abort_unless($extension, 422, 'Unsupported image format.');
        $path = $file->storeAs('cms-media', Str::uuid().'.'.$extension, 'public');
        abort_unless($path, 500, 'Image could not be stored.');
        try {
            $id = DB::table('cms_media')->insertGetId(['title' => $data['title'] ?? Str::limit(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), 200, ''), 'path' => $path, 'uploaded_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
        } catch (\Throwable $exception) {
            Storage::disk('public')->delete($path);
            throw $exception;
        }
        return response()->json($this->item(DB::table('cms_media')->find($id)), 201);
    }

    public function assets(Request $request, MarketplaceFeatureService $features, AssetMediaPresentationService $media): JsonResponse
    {
        abort_unless($features->enabled('store'), 404);
        abort_unless($request->user()->hasPermission('manage_images'), 403);
        $data = $request->validate(['search' => ['nullable', 'string', 'max:200'], 'page' => ['nullable', 'integer', 'min:1']]);
        $rows = Asset::query()->discoverable()->with('activeFiles')->when($data['search'] ?? null, fn ($q, $search) => $q->where('title', 'like', '%'.$search.'%'))->orderByDesc('id')->paginate(48);
        $images = $rows->getCollection()->map(function (Asset $asset) use ($media) {
            $file = $asset->activeFiles->first(fn (AssetFile $file) => in_array($file->role, [AssetFileRole::Thumbnail, AssetFileRole::Icon, AssetFileRole::Poster, AssetFileRole::Preview], true) && ! $file->is_downloadable && $media->previewKind($file) === 'image');
            if (! $file) return null;
            $url = route('admin.assets.files.preview', [$asset, $file], false);
            return ['id' => $asset->id, 'title' => $asset->title, 'slug' => $asset->slug, 'photographer' => $asset->photographer, 'thumbnail_url' => $url, 'icon_url' => $url, 'high_res_url' => $url, 'public_url' => null];
        })->filter()->values();
        return response()->json(['images' => $images, 'has_more' => $rows->hasMorePages()]);
    }

    private function item(object $row): array
    {
        $url = Storage::disk('public')->url($row->path);
        // Keep local links portable and valid in the CMS URL schema.
        if (str_starts_with($url, rtrim(config('app.url'), '/').'/')) {
            $url = substr($url, strlen(rtrim(config('app.url'), '/')));
        }
        return ['id' => $row->id, 'title' => $row->title, 'slug' => (string) $row->id, 'photographer' => null, 'thumbnail_url' => $url, 'icon_url' => $url, 'high_res_url' => $url, 'public_url' => $url];
    }
}
