<?php

namespace App\Services\Cms;

use App\Models\CmsPageVersion;
use App\Models\PublicPage;
use App\Services\AdminActivityService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class HomepageSelection
{
    public function selectedId(): ?int
    {
        $id = DB::table('cms_homepage_settings')->where('id', 1)->value('public_page_id');
        return $id === null ? null : (int) $id;
    }

    public function eligible()
    {
        return PublicPage::query()->published()->where('page_type', PublicPage::TYPE_STANDARD)
            ->whereHas('cmsVersions', fn ($q) => $q->where('state', CmsPageVersion::PUBLISHED));
    }

    public function activePage(): ?PublicPage
    {
        return $this->eligible()->where('id', DB::table('cms_homepage_settings')->where('id', 1)->select('public_page_id'))->first();
    }

    public function select(?int $id, ?int $expectedId): void
    {
        DB::transaction(function () use ($id, $expectedId) {
            // Always acquire the page lock before the selection lock, as unpublish/delete do.
            $page = $id === null ? null : PublicPage::query()->lockForUpdate()->find($id);
            $row = DB::table('cms_homepage_settings')->where('id', 1)->lockForUpdate()->first();
            $old = $row->public_page_id === null ? null : (int) $row->public_page_id;
            if ($old !== $expectedId) {
                throw ValidationException::withMessages(['public_page_id' => 'The homepage selection has changed. Reload before trying again.']);
            }
            if ($id !== null && (!$page || !$page->isPublished() || $page->page_type !== PublicPage::TYPE_STANDARD || !app(PageVersionService::class)->latestPublished($page))) {
                throw ValidationException::withMessages(['public_page_id' => 'Choose a published standard CMS page.']);
            }
            if ($old === $id) return;
            DB::table('cms_homepage_settings')->where('id', 1)->update(['public_page_id' => $id]);
            app(AdminActivityService::class)->log(action: 'cms_homepage_changed', subject: $page, fieldName: 'homepage_page_id', oldValue: $old, newValue: $id, description: $page ? 'Activated CMS homepage.' : 'Restored original homepage.');
        }, 3);
    }

    // Call within a transaction that already holds the page row lock.
    public function assertNotActive(PublicPage $page, string $field = 'layout'): void
    {
        $row = DB::table('cms_homepage_settings')->where('id', 1)->lockForUpdate()->first();
        if ($row->public_page_id !== null && (int) $row->public_page_id === (int) $page->id) {
            throw ValidationException::withMessages([$field => 'Switch to another homepage or restore the original homepage in Site Settings before removing this page.']);
        }
    }
}
