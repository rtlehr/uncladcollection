<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Cms\LayoutValidator;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CmsTemplateController extends Controller
{
    private function item(object $row): array {
        return ['id'=>$row->id,'name'=>$row->name,'scope'=>$row->scope,'description'=>$row->description,'layout'=>json_decode($row->layout,true,512,JSON_THROW_ON_ERROR)];
    }
    public function index(): JsonResponse {
        return response()->json(['templates'=>DB::table('cms_templates')->orderBy('name')->get()->map(fn ($row)=>$this->item($row))]);
    }
    private function data(Request $request, LayoutValidator $validator, ?int $id=null): array {
        $data=$request->validate(['name'=>['required','string','max:120'],'scope'=>['required','in:page,section'],'description'=>['nullable','string','max:500'],'layout'=>['required','array']]);
        $unique=Rule::unique('cms_templates','name')->where('scope',$data['scope']);
        if ($id!==null) $unique->ignore($id);
        $request->validate(['name'=>[$unique]]);
        $layout=$validator->validate($data['layout']);
        if ($data['scope']==='section' && count($layout['sections'])!==1) throw ValidationException::withMessages(['layout.sections'=>'A section template must contain exactly one section.']);
        $data['layout']=json_encode($layout,JSON_THROW_ON_ERROR);
        $data['description']=$data['description']??null;
        return $data;
    }
    public function store(Request $request, LayoutValidator $validator): JsonResponse {
        $id=DB::table('cms_templates')->insertGetId([...$this->data($request,$validator),'created_at'=>now(),'updated_at'=>now()]);
        return response()->json($this->item(DB::table('cms_templates')->find($id)),201);
    }
    public function update(Request $request,int $template,LayoutValidator $validator): JsonResponse {
        abort_unless(DB::table('cms_templates')->find($template),404);
        DB::table('cms_templates')->where('id',$template)->update([...$this->data($request,$validator,$template),'updated_at'=>now()]);
        return response()->json($this->item(DB::table('cms_templates')->find($template)));
    }
    public function destroy(int $template): JsonResponse {
        abort_unless(DB::table('cms_templates')->where('id',$template)->delete(),404);
        return response()->json(['deleted'=>true]);
    }
}
