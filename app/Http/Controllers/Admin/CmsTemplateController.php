<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivity;
use App\Services\Cms\LayoutValidator;
use App\Services\Cms\LinkedStyleService;
use App\Services\Cms\TemplateLibrary;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CmsTemplateController extends Controller
{
    private function item(object $row): array {
        return [...app(TemplateLibrary::class)->metadata($row),'id'=>$row->id,'name'=>$row->name,'scope'=>$row->scope,'description'=>$row->description,'is_shared'=>(bool)$row->is_shared,'layout'=>app(LinkedStyleService::class)->resolve(json_decode($row->layout,true,512,JSON_THROW_ON_ERROR))];
    }
    public function export(int $template, \App\Services\Cms\DesignPortability $portability): JsonResponse {
        $row = DB::table('cms_templates')->find($template);
        abort_unless($row, 404);
        
        $item=$this->item($row);
        unset($item['category_id'],$item['thumbnail_media_id'],$item['thumbnail_url'],$item['created_at'],$item['updated_at']);
        return response()->json($portability->envelope('template', $item));
    }
    public function import(Request $request, LayoutValidator $validator, \App\Services\Cms\DesignPortability $portability): JsonResponse {
        $data = $request->validate(['package'=>['required','array'], 'name'=>['nullable','string','max:120']]);
        $item = $portability->unpack($data['package'], 'template');
        if (!empty($data['name'])) $item['name'] = $data['name'];
        return DB::transaction(function () use ($request,$validator,$item) {
            $category=validator($item,['category'=>['nullable','string','max:80']])->validate()['category']??null;
            if ($category!==null && trim($category)!=='') {
                DB::table('cms_template_categories')->insertOrIgnore(['name'=>trim($category)]);
                $item['category_id']=DB::table('cms_template_categories')->where('name',trim($category))->value('id');
            }
            $request->replace($item);
            return $this->store($request,$validator);
        });
    }
    public function index(Request $request): JsonResponse {
        return response()->json(['categories'=>DB::table('cms_template_categories')->orderBy('name')->get(), 'favorites'=>DB::table('cms_template_favorites')->where('user_id',$request->user()->id)->pluck('template_key'), 'usage'=>(object)DB::table('cms_template_usage')->pluck('applications','template_key')->all(), 'templates'=>DB::table('cms_templates')->leftJoin('cms_template_categories','cms_templates.category_id','=','cms_template_categories.id')->leftJoin('cms_media','cms_templates.thumbnail_media_id','=','cms_media.id')->select('cms_templates.*','cms_template_categories.name as library_category_name','cms_media.path as library_thumbnail_path')->orderBy('cms_templates.name')->get()->map(fn ($row)=>$this->item($row)), 'footerStarters'=>app(\App\Services\Cms\FooterStarterTemplates::class)->all(), 'pageStarters'=>app(\App\Services\Cms\PageStarterTemplates::class)->all(), 'sectionStarters'=>app(\App\Services\Cms\SectionStarterTemplates::class)->all()])->header('Cache-Control','private, no-store');
    }
    private function data(Request $request, LayoutValidator $validator, ?int $id=null): array {
        $data=$request->validate(['name'=>['required','string','max:120'],'scope'=>['required','in:page,section'],'description'=>['nullable','string','max:500'],'layout'=>['required','array'],...app(TemplateLibrary::class)->rules()]);
        $unique=Rule::unique('cms_templates','name')->where('scope',$data['scope']);
        if ($id!==null) $unique->ignore($id);
        $request->validate(['name'=>[$unique]]);
        $layout=$validator->validate($data['layout']);
        if ($data['scope']==='section') {
            if (count($layout['sections'])!==1) throw ValidationException::withMessages(['layout.sections'=>'A section template must contain exactly one section.']);
            // Section templates always contain concrete content, never a nested shared reference.
            unset($layout['sections'][0]['shared_section_id']);
        }
        $data['layout']=json_encode($layout,JSON_THROW_ON_ERROR);
        $data['description']=$data['description']??null;
        return app(TemplateLibrary::class)->encode($data);
    }
    public function store(Request $request, LayoutValidator $validator): JsonResponse {
        $favorite=$request->validate(['favorite'=>['sometimes','boolean']])['favorite']??false;
        return DB::transaction(function () use ($request,$validator,$favorite) {
            $id=DB::table('cms_templates')->insertGetId([...$this->data($request,$validator),'created_at'=>now(),'updated_at'=>now()]);
            if ($favorite) DB::table('cms_template_favorites')->insert(['user_id'=>$request->user()->id,'template_key'=>'saved:'.$id]);
            return response()->json($this->item(DB::table('cms_templates')->find($id)),201);
        });
    }
    public function update(Request $request,int $template,LayoutValidator $validator): JsonResponse {
        return DB::transaction(function () use ($request,$template,$validator) {
            $old=DB::table('cms_templates')->lockForUpdate()->find($template);
            abort_unless($old,404);
            if ($old->is_shared) abort_unless($request->user()->hasPermission('publish_public_pages'),403);
            $data=$this->data($request,$validator,$template);
            if ($old->is_shared && $data['scope']!=='section') throw ValidationException::withMessages(['scope'=>'Shared sections cannot change template type.']);
            DB::table('cms_templates')->where('id',$template)->update([...$data,'updated_at'=>now()]);
            $updated=DB::table('cms_templates')->find($template);
            if ($old->is_shared) $this->audit($request,$updated,'cms_shared_section_updated',$this->item($old),$this->item($updated));
            return response()->json($this->item($updated));
        },3);
    }
    public function share(Request $request,int $template): JsonResponse {
        abort_unless($request->user()->hasPermission('publish_public_pages'),403);
        return DB::transaction(function () use ($request,$template) {
            $old=DB::table('cms_templates')->lockForUpdate()->find($template);
            abort_unless($old,404);
            if ($old->scope!=='section') throw ValidationException::withMessages(['scope'=>'Only section templates can be shared.']);
            if (!$old->is_shared) {
                DB::table('cms_templates')->where('id',$template)->update(['is_shared'=>true,'updated_at'=>now()]);
                $updated=DB::table('cms_templates')->find($template);
                $this->audit($request,$updated,'cms_section_shared',$this->item($old),$this->item($updated));
                return response()->json($this->item($updated));
            }
            return response()->json($this->item($old));
        },3);
    }
    public function destroy(int $template): JsonResponse {
        return DB::transaction(function () use ($template) {
            $row=DB::table('cms_templates')->lockForUpdate()->find($template);
            abort_unless($row,404);
            if ($row->is_shared) throw ValidationException::withMessages(['template'=>'Shared sections cannot be deleted because saved pages and revisions may reference them.']);
            DB::table('cms_template_favorites')->where('template_key','saved:'.$template)->delete();
            DB::table('cms_template_usage')->where('template_key','saved:'.$template)->delete();
            DB::table('cms_templates')->where('id',$template)->delete();
            return response()->json(['deleted'=>true]);
        },3);
    }
    public function metadata(Request $request,int $template,TemplateLibrary $library): JsonResponse {
        return DB::transaction(function () use ($request,$template,$library) {
            $row=DB::table('cms_templates')->lockForUpdate()->find($template); abort_unless($row,404);
            if ($row->is_shared) abort_unless($request->user()->hasPermission('publish_public_pages'),403);
            $data=$request->validate(['name'=>['required','string','max:120',Rule::unique('cms_templates','name')->where('scope',$row->scope)->ignore($template)],'description'=>['nullable','string','max:500'],...$library->rules()]);
            DB::table('cms_templates')->where('id',$template)->update([...$library->encode($data),'updated_at'=>now()]);
            $updated=DB::table('cms_templates')->find($template);
            if ($row->is_shared) $this->audit($request,$updated,'cms_shared_section_metadata_updated',$this->item($row),$this->item($updated));
            return response()->json($this->item($updated));
        });
    }
    public function category(Request $request,?int $category=null): JsonResponse {
        $data=$request->validate(['name'=>['required','string','max:80',Rule::unique('cms_template_categories','name')->ignore($category)]]);
        if ($category===null) $category=DB::table('cms_template_categories')->insertGetId($data);
        else { abort_unless(DB::table('cms_template_categories')->where('id',$category)->exists(),404); DB::table('cms_template_categories')->where('id',$category)->update($data); }
        return response()->json(DB::table('cms_template_categories')->find($category));
    }
    public function deleteCategory(int $category): JsonResponse {
        abort_unless(DB::table('cms_template_categories')->where('id',$category)->delete(),404);
        return response()->json(['deleted'=>true]);
    }
    public function favorite(Request $request,TemplateLibrary $library): JsonResponse {
        $data=$request->validate(['key'=>['required','string','max:100'],'favorite'=>['required','boolean']]);
        $library->checkKey($data['key']);
        $key=['user_id'=>$request->user()->id,'template_key'=>$data['key']];
        if ($data['favorite']) DB::table('cms_template_favorites')->insertOrIgnore($key);
        else DB::table('cms_template_favorites')->where($key)->delete();
        return response()->json(['favorite'=>$data['favorite']]);
    }
    public function recordApplication(Request $request,TemplateLibrary $library): JsonResponse {
        $data=$request->validate(['key'=>['required','string','max:100']]); $library->checkKey($data['key']);
        $key=['template_key'=>$data['key']];
        DB::table('cms_template_usage')->insertOrIgnore([...$key,'applications'=>0]);
        DB::table('cms_template_usage')->where($key)->increment('applications');
        return response()->json(['applications'=>DB::table('cms_template_usage')->where($key)->value('applications')]);
    }
    private function audit(Request $request,object $row,string $action,array $before,array $after): void {
        AdminActivity::create(['user_id'=>$request->user()->id,'subject_name'=>$row->name,'action'=>$action,'field_name'=>'cms_template:'.$row->id,'old_value'=>json_encode($before,JSON_THROW_ON_ERROR),'new_value'=>json_encode($after,JSON_THROW_ON_ERROR),'description'=>'Shared CMS section '.$row->name.' ('.$row->id.').']);
    }
}
