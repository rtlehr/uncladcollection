<?php

namespace App\Services\Cms;

use App\Models\CmsPageVersion;
use App\Models\PublicPage;
use App\Services\AdminActivityService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FooterSelection
{
    public function selectedId(): ?int
    {
        $id = DB::table('cms_footer_settings')->where('id', 1)->value('public_page_id');
        return $id === null ? null : (int) $id;
    }

    public function eligible()
    {
        return PublicPage::query()->published()->where('page_type', PublicPage::TYPE_STANDARD)
            ->whereHas('cmsVersions', fn ($q) => $q->where('state', CmsPageVersion::PUBLISHED));
    }

    public function activePage(): ?PublicPage
    {
        return $this->eligible()->where('id', DB::table('cms_footer_settings')->where('id', 1)->select('public_page_id'))->first();
    }

    public function select(?int $id, ?int $expectedId): void
    {
        DB::transaction(function () use ($id, $expectedId) {
            // Always acquire the page lock before the selection lock, as unpublish/delete do.
            $page = $id === null ? null : PublicPage::query()->lockForUpdate()->find($id);
            $row = DB::table('cms_footer_settings')->where('id', 1)->lockForUpdate()->first();
            $old = $row->public_page_id === null ? null : (int) $row->public_page_id;
            if ($old !== $expectedId) {
                throw ValidationException::withMessages(['public_page_id' => 'The footer selection has changed. Reload before trying again.']);
            }
            if ($id !== null && (!$page || !$page->isPublished() || $page->page_type !== PublicPage::TYPE_STANDARD || !app(PageVersionService::class)->latestPublished($page))) {
                throw ValidationException::withMessages(['public_page_id' => 'Choose a published standard CMS page.']);
            }
            if ($old === $id) return;
            DB::table('cms_footer_settings')->where('id', 1)->update(['public_page_id' => $id]);
            app(AdminActivityService::class)->log(action: 'cms_footer_changed', subject: $page, fieldName: 'footer_page_id', oldValue: $old, newValue: $id, description: $page ? 'Activated CMS footer.' : 'Restored original footer.');
        }, 3);
    }

    public function publicPayload(): ?array
    {
        $page = $this->activePage();
        if (!$page || !($version = app(PageVersionService::class)->latestPublished($page))) return null;
        $content = app(DynamicBlockContent::class);
        $layout = app(LinkedStyleService::class)->resolve($version->layout);
        $types = collect($layout['sections'])->flatMap(fn ($section) => $section['columns'])->flatMap(fn ($column) => $column['blocks'])->pluck('type')->unique();
        $dynamic = [];
        foreach (['featured_products', 'featured_collections', 'latest_articles'] as $type) {
            if ($types->contains($type)) $dynamic[$type] = $content->items($type);
        }
        return [
            'layout' => $layout,
            'catalog' => app(BlockRegistry::class)->catalog(),
            'dynamicContent' => $dynamic,
            'statistics' => $types->contains('statistics') ? $content->statistics() : [],
        ];
    }

    // Call within a transaction that already holds the page row lock.
    public function assertNotActive(PublicPage $page, string $field = 'layout'): void
    {
        $row = DB::table('cms_footer_settings')->where('id', 1)->lockForUpdate()->first();
        if ($row->public_page_id !== null && (int) $row->public_page_id === (int) $page->id) {
            throw ValidationException::withMessages([$field => 'Switch to another footer or restore the original footer in Site Settings before removing this page.']);
        }
    }
}
