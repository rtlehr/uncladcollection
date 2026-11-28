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

    // Public callers must additionally check page publication status.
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
            $this->assertStandard($locked);
            if ($this->latestPublished($locked)?->revision > $draft->revision && $locked->isPublished()) {
                throw ValidationException::withMessages(['layout' => 'This draft has already been published.']);
            }
            $version = $this->append($locked, $actor, $this->validator->validate($draft->layout), CmsPageVersion::PUBLISHED);
            $locked->update(['status' => PublicPage::STATUS_PUBLISHED, 'is_active' => true, 'published_at' => now(), 'updated_by_user_id' => $actor->id]);
            $this->audit($locked, $actor, 'cms_published', $version->revision);
            return $version;
        }, 3);
    }

    public function restore(PublicPage $page, User $actor, int $revisionId, ?int $expectedDraftId): CmsPageVersion
    {
        Gate::forUser($actor)->authorize('update', $page);
        return DB::transaction(function () use ($page, $actor, $revisionId, $expectedDraftId) {
            $locked = PublicPage::query()->lockForUpdate()->findOrFail($page->id);
            $this->assertDraft($locked, $expectedDraftId);
            $source = $locked->cmsVersions()->findOrFail($revisionId);
            $draft = $this->append($locked, $actor, $this->validator->validate($source->layout), CmsPageVersion::DRAFT);
            $this->audit($locked, $actor, 'cms_restored', $draft->revision, $source->revision);
            return $draft;
        }, 3);
    }

    public function unpublish(PublicPage $page, User $actor, int $expectedPublishedId): void
    {
        Gate::forUser($actor)->authorize('update', $page);
        Gate::forUser($actor)->authorize('publish', $page);
        DB::transaction(function () use ($page, $actor, $expectedPublishedId) {
            $locked = PublicPage::query()->lockForUpdate()->findOrFail($page->id);
            $this->assertStandard($locked);
            app(HomepageSelection::class)->assertNotActive($locked);
            app(FooterSelection::class)->assertNotActive($locked);
            $published = $this->latestPublished($locked);
            if ($published?->id !== $expectedPublishedId || !$locked->isPublished()) {
                throw ValidationException::withMessages(['layout' => 'Publication has changed. Reload before unpublishing.']);
            }
            $locked->update(['status' => PublicPage::STATUS_DRAFT, 'is_active' => false, 'published_at' => null, 'updated_by_user_id' => $actor->id]);
            $this->audit($locked, $actor, 'cms_unpublished', $published->revision);
        }, 3);
    }

    private function assertStandard(PublicPage $page): void
    {
        if ($page->page_type !== PublicPage::TYPE_STANDARD) {
            throw ValidationException::withMessages(['layout' => 'Only standard pages can be published with the Page Builder.']);
        }
    }

    private function audit(PublicPage $page, User $actor, string $action, int $revision, ?int $source = null): void
    {
        $page->activities()->create([
            'user_id' => $actor->id, 'subject_name' => $page->title, 'action' => $action,
            'field_name' => 'cms_revision', 'old_value' => $source === null ? null : (string) $source,
            'new_value' => (string) $revision, 'description' => $action.' revision '.$revision,
        ]);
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
