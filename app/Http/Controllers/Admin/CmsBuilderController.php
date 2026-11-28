<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PublicPage;
use App\Services\Cms\BlockRegistry;
use App\Services\Cms\DynamicBlockContent;
use App\Services\Cms\PageVersionService;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class CmsBuilderController extends Controller
{
    public function edit(Request $request, PublicPage $publicPage, PageVersionService $versions, BlockRegistry $registry, DynamicBlockContent $content): Response
    {
        $draft = $versions->latestDraft($publicPage, $request->user());
        return Inertia::render('Admin/PublicPages/Builder', [
            'publicPage' => $publicPage->only(['title', 'slug', 'page_type']),
            'draft' => $draft?->only(['id', 'revision', 'layout']),
            'catalog' => $registry->catalog(),
            'dynamicContent' => $content->previewCatalog(),
            'canUseAssetLibrary' => $request->user()->hasPermission('manage_images') && app(\App\Services\MarketplaceFeatureService::class)->enabled('store'),
        ]);
    }

    public function update(Request $request, PublicPage $publicPage, PageVersionService $versions): RedirectResponse
    {
        $this->authorize('update', $publicPage);
        $data = $request->validate(['expected_draft_id' => ['present', 'nullable', 'integer'], 'layout' => ['required', 'array']]);
        $versions->saveDraft($publicPage, $request->user(), $data['layout'], $data['expected_draft_id'] === null ? null : (int) $data['expected_draft_id']);
        return redirect()->route('admin.public-pages.builder.edit', $publicPage)->with('success', 'CMS draft saved.');
    }
}
