<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PublicPage;
use App\Services\AdminActivityService;
use App\Services\Cms\NavigationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;


class CmsNavigationController extends Controller
{
    public function index(Request $request)
    {
        return app(SiteSettingController::class)->index(true);
    }

    public function editorData(Request $request): array
    {
        $row=DB::table('cms_navigation')->find(1);
        return [
            'draft'=>json_decode($row->draft,true), 'published'=>$row->published!==null, 'active'=>(bool)$row->active,
            'appearance'=>json_decode($row->draft_appearance ?? '[]',true) ?? [], 'icons'=>NavigationService::ICONS,
            'revision'=>(int)$row->revision, 'hasChanges'=>json_decode($row->draft_appearance ?? '[]',true)!==json_decode($row->published_appearance ?? '[]',true) || $row->published===null || json_decode($row->draft,true)!==json_decode($row->published,true),
            'pages'=>$this->pages($request), 'features'=>array_keys(config('marketplace-features')),
            'destinations'=>NavigationService::DESTINATIONS,'canPublish'=>$request->user()->hasPermission('publish_public_pages'),
        ];
    }
    private function pages(Request $request): array
    {
        $canManage = $request->user()->hasPermission('manage_public_pages') && $request->user()->hasPermission('publish_public_pages');
        $homepage = app(\App\Services\Cms\HomepageSelection::class)->selectedId();
        $footer = app(\App\Services\Cms\FooterSelection::class)->selectedId();
        return PublicPage::query()->orderBy('title')
            ->select('public_pages.*')->addSelect(['draft_id' => \App\Models\CmsPageVersion::query()->select('id')->whereColumn('public_page_id', 'public_pages.id')->where('state', 'draft')->orderByDesc('revision')->limit(1),
                'published_id' => \App\Models\CmsPageVersion::query()->select('id')->whereColumn('public_page_id', 'public_pages.id')->where('state', 'published')->orderByDesc('revision')->limit(1)])
            ->get()->map(function (PublicPage $page) use ($canManage, $homepage, $footer) {
                $live = $page->isPublished();
                $standard = $page->page_type === PublicPage::TYPE_STANDARD;
                return ['id' => $page->id, 'title' => $page->title, 'status' => $page->status,
                    'live' => $live, 'draft_id' => $canManage ? $page->draft_id : null,
                    'published_id' => $canManage ? $page->published_id : null,
                    'can_publish' => $canManage && $standard && !$live && $page->draft_id !== null,
                    'can_unpublish' => $canManage && $standard && $live && $page->published_id !== null && $homepage !== $page->id && $footer !== $page->id,
                    'homepage' => $homepage === $page->id];
            })->all();
    }

    public function pagePublication(Request $request, PublicPage $publicPage, \App\Services\Cms\PageVersionService $versions)
    {
        $data = $request->validate(['action' => 'required|in:publish,unpublish', 'expected_id' => 'required|integer|min:1']);
        $this->authorize('update', $publicPage);
        $this->authorize('publish', $publicPage);
        if ($data['action'] === 'publish') {
            $versions->publishDraft($publicPage, $request->user(), (int) $data['expected_id']);
        } else {
            $versions->unpublish($publicPage, $request->user(), (int) $data['expected_id']);
        }
        return redirect()->route('admin.navigation.index')->with('success', 'Page publication updated.');
    }

    public function update(Request $request, NavigationService $service)
    {
        $data=$request->validate(['revision'=>'required|integer|min:0','items'=>'present|array','appearance'=>'sometimes|array','action'=>'required|in:save,publish,legacy']);
        if ($data['action']!=='save') abort_unless($request->user()->hasPermission('publish_public_pages'),403);
        DB::transaction(function () use ($data,$service) {
            $row=DB::table('cms_navigation')->where('id',1)->lockForUpdate()->first();
            if ((int)$row->revision!==(int)$data['revision']) throw ValidationException::withMessages(['revision'=>'Navigation changed elsewhere. Reload before saving.']);
            $update=['revision'=>$row->revision+1];
            if ($data['action']==='legacy') $update['active']=false;
            else {
                $items=$service->validate($data['action']==='publish' ? (json_decode($row->draft,true) ?? []) : $data['items']);
                $update['draft']=json_encode($items,JSON_THROW_ON_ERROR);
                $savedAppearance=json_decode($row->draft_appearance ?? '[]',true) ?? [];
                $appearance=$service->validateAppearance($data['action']==='publish' ? $savedAppearance : ($data['appearance'] ?? $savedAppearance));
                $update['draft_appearance']=json_encode($appearance,JSON_THROW_ON_ERROR); 
                if ($data['action']==='publish') { $update['published']=$update['draft']; $update['published_appearance']=$update['draft_appearance']; $update['active']=true; }
            }
            DB::table('cms_navigation')->where('id',1)->update($update);
            if ($data['action']!=='save') app(AdminActivityService::class)->log(action:'cms_navigation_'.$data['action'],fieldName:'navigation',oldValue:json_encode(['items'=>json_decode($row->published ?? '[]',true),'appearance'=>json_decode($row->published_appearance ?? '[]',true),'active'=>(bool)$row->active]),newValue:json_encode(['items'=>json_decode($update['published']??$row->published??'[]',true),'appearance'=>json_decode($update['published_appearance']??$row->published_appearance??'[]',true),'active'=>$update['active']??(bool)$row->active]),description:'Public navigation changed.');
        },3);
        return redirect()->route('admin.navigation.index')->with('success','Navigation updated.');
    }
}
