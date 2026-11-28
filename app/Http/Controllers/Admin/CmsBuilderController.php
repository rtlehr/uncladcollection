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
    public function importHomepage(Request $request, \App\Services\Cms\HomepageImportService $import): RedirectResponse
    {
        $page = $import->create($request->user());
        return redirect()->route('admin.public-pages.builder.edit', $page)->with('success', 'Homepage draft imported. The live homepage is unchanged.');
    }

    public function preview(Request $request, PublicPage $publicPage, PageVersionService $versions, BlockRegistry $registry, DynamicBlockContent $content): \Symfony\Component\HttpFoundation\Response
    {
        $draft = $versions->latestDraft($publicPage, $request->user());
        if ($request->has('revision')) {
            $data = $request->validate(['revision' => ['required', 'integer', 'min:1']]);
            $draft = $publicPage->cmsVersions()->findOrFail($data['revision']);
        }
        abort_unless($draft, 404);
        return Inertia::render('Admin/PublicPages/Preview', [
            'title' => $publicPage->title,
            'preview' => true,
            'revision' => $draft->revision,
            'layout' => app(\App\Services\Cms\LinkedStyleService::class)->resolve($draft->layout),
            'catalog' => $registry->catalog(),
            'dynamicContent' => $content->previewCatalog(),
            'statistics' => $content->statistics(),
        ])->toResponse($request)->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function edit(Request $request, PublicPage $publicPage, PageVersionService $versions, BlockRegistry $registry, DynamicBlockContent $content): Response
    {
        $draft = $versions->latestDraft($publicPage, $request->user());
        return Inertia::render('Admin/PublicPages/Builder', [
            'publicPage' => $publicPage->only(['title', 'slug', 'page_type']),
            'draft' => $draft ? [...$draft->only(['id', 'revision']), 'layout' => app(\App\Services\Cms\LinkedStyleService::class)->resolve($draft->layout)] : null,
            'canManageSharedStyles' => $request->user()->hasPermission('publish_public_pages'),
            'publication' => [
                'canPublish' => $publicPage->page_type === PublicPage::TYPE_STANDARD && $request->user()->can('publish', $publicPage),
                'live' => $publicPage->isPublished(),
                'published' => $versions->latestPublished($publicPage)?->only(['id', 'revision']),
                'history' => $publicPage->cmsVersions()->with('author:id,name')->orderByDesc('revision')->get(['id','revision','state','created_at','created_by_user_id'])->map(fn ($v) => [...$v->only(['id','revision','state','created_at','created_by_user_id']), 'author' => $v->author?->name])->all(),
                'isFooter' => app(\App\Services\Cms\FooterSelection::class)->selectedId() === $publicPage->id,
                'isHomepage' => app(\App\Services\Cms\HomepageSelection::class)->selectedId() === $publicPage->id,
                'url' => app(\App\Services\Cms\HomepageSelection::class)->selectedId() === $publicPage->id ? route('home', absolute: false) : $publicPage->publicUrl(),
            ],
            'catalog' => $registry->catalog(),
            'dynamicContent' => $content->previewCatalog(),
            'statistics' => $content->statistics(),
            'canUseAssetLibrary' => $request->user()->hasPermission('manage_images') && app(\App\Services\MarketplaceFeatureService::class)->enabled('store'),
        ]);
    }

    public function publish(Request $request, PublicPage $publicPage, PageVersionService $versions): RedirectResponse
    {
        $this->authorize('publish', $publicPage);
        $data = $request->validate(['expected_draft_id' => ['required','integer']]);
        $versions->publishDraft($publicPage, $request->user(), (int) $data['expected_draft_id']);
        return redirect()->route('admin.public-pages.builder.edit', $publicPage)->with('success', 'CMS page published.');
    }

    public function unpublish(Request $request, PublicPage $publicPage, PageVersionService $versions): RedirectResponse
    {
        $this->authorize('publish', $publicPage);
        $data = $request->validate(['expected_published_id' => ['required','integer']]);
        $versions->unpublish($publicPage, $request->user(), (int) $data['expected_published_id']);
        return redirect()->route('admin.public-pages.builder.edit', $publicPage)->with('success', 'CMS page unpublished.');
    }

    public function restore(Request $request, PublicPage $publicPage, PageVersionService $versions): RedirectResponse
    {
        $this->authorize('update', $publicPage);
        $data = $request->validate(['revision_id' => ['required','integer'], 'expected_draft_id' => ['present','nullable','integer']]);
        $versions->restore($publicPage, $request->user(), (int) $data['revision_id'], $data['expected_draft_id'] === null ? null : (int) $data['expected_draft_id']);
        return redirect()->route('admin.public-pages.builder.edit', $publicPage)->with('success', 'Revision restored as a new draft.');
    }

    public function update(Request $request, PublicPage $publicPage, PageVersionService $versions): RedirectResponse
    {
        $this->authorize('update', $publicPage);
        $data = $request->validate(['expected_draft_id' => ['present', 'nullable', 'integer'], 'layout' => ['required', 'array']]);
        $versions->saveDraft($publicPage, $request->user(), $data['layout'], $data['expected_draft_id'] === null ? null : (int) $data['expected_draft_id']);
        return redirect()->route('admin.public-pages.builder.edit', $publicPage)->with('success', 'CMS draft saved.');
    }
}
