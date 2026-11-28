<?php

namespace App\Services\Cms;

use App\Models\CmsPageVersion;
use App\Models\PublicPage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class PageVersionService
{
    public function __construct(private readonly LayoutValidator $validator) {}

    public function latestDraft(PublicPage $page, User $actor): ?CmsPageVersion
    {
        Gate::forUser($actor)->authorize('update', $page);
        return $page->cmsVersions()->where('state', CmsPageVersion::DRAFT)->orderByDesc('revision')->first();
    }

    // Internal lookup only. A future public renderer must additionally check page publication status.
    public function latestPublished(PublicPage $page): ?CmsPageVersion
    {
        return $page->cmsVersions()->where('state', CmsPageVersion::PUBLISHED)->orderByDesc('revision')->first();
    }

    public function saveDraft(PublicPage $page, User $actor, array $layout, ?int $expectedDraftId): CmsPageVersion
    {
        Gate::forUser($actor)->authorize('update', $page);
        $layout = $this->validator->validate($layout);
        return DB::transaction(function () use ($page, $actor, $layout, $expectedDraftId) {
            $locked = PublicPage::query()->lockForUpdate()->findOrFail($page->id);
            $this->assertDraft($locked, $expectedDraftId);
            return $this->append($locked, $actor, $layout, CmsPageVersion::DRAFT);
        }, 3);
    }

    public function publishDraft(PublicPage $page, User $actor, int $expectedDraftId): CmsPageVersion
    {
        Gate::forUser($actor)->authorize('update', $page);
        Gate::forUser($actor)->authorize('publish', $page);
        return DB::transaction(function () use ($page, $actor, $expectedDraftId) {
            $locked = PublicPage::query()->lockForUpdate()->findOrFail($page->id);
            $draft = $this->assertDraft($locked, $expectedDraftId);
            if ($this->latestPublished($locked)?->revision > $draft->revision) {
                throw ValidationException::withMessages(['layout' => 'This draft has already been published.']);
            }
            return $this->append($locked, $actor, $this->validator->validate($draft->layout), CmsPageVersion::PUBLISHED);
        }, 3);
    }

    private function assertDraft(PublicPage $page, ?int $expectedDraftId): ?CmsPageVersion
    {
        $draft = $page->cmsVersions()->where('state', CmsPageVersion::DRAFT)->orderByDesc('revision')->first();
        if ($draft?->id !== $expectedDraftId) {
            throw ValidationException::withMessages(['layout' => 'The draft has changed. Reload before saving or publishing.']);
        }
        return $draft;
    }

    private function append(PublicPage $page, User $actor, array $layout, string $state): CmsPageVersion
    {
        return $page->cmsVersions()->create([
            'revision' => ((int) $page->cmsVersions()->max('revision')) + 1,
            'state' => $state,
            'layout' => $layout,
            'created_by_user_id' => $actor->id,
        ]);
    }
}
