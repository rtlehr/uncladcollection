<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Cms\StyleValidator;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CmsStylePresetController extends Controller
{
    private function item(object $row): array {
        return ['id'=>$row->id, 'name'=>$row->name, 'scope'=>$row->scope, 'design'=>json_decode($row->design, true, 512, JSON_THROW_ON_ERROR)];
    }
    public function index(): JsonResponse {
        return response()->json(['presets'=>DB::table('cms_style_presets')->orderBy('name')->get()->map(fn ($row)=>$this->item($row))]);
    }
    private function data(Request $request, StyleValidator $validator, ?int $id = null): array {
        $data = $request->validate([
            'name'=>['required','string','max:120'], 'scope'=>['required','in:Section,Column,Block'],
            'design'=>['required','array:desktop,tablet,mobile'],
            'design.desktop'=>['present','array'], 'design.tablet'=>['present','array'], 'design.mobile'=>['present','array'],
        ]);
        $unique = Rule::unique('cms_style_presets','name')->where('scope', $data['scope']);
        if ($id !== null) $unique->ignore($id);
        $request->validate(['name'=>[$unique]]);
        foreach ($data['design'] as $device=>$style) $validator->validate(['style'=>$style], "design.$device");
        $data['design'] = json_encode($data['design'], JSON_THROW_ON_ERROR);
        return $data;
    }
    public function store(Request $request, StyleValidator $validator): JsonResponse {
        $id = DB::table('cms_style_presets')->insertGetId([...$this->data($request,$validator), 'created_at'=>now(),'updated_at'=>now()]);
        return response()->json($this->item(DB::table('cms_style_presets')->find($id)),201);
    }
    public function update(Request $request, int $preset, StyleValidator $validator): JsonResponse {
        abort_unless(DB::table('cms_style_presets')->find($preset),404);
        DB::table('cms_style_presets')->where('id',$preset)->update([...$this->data($request,$validator,$preset),'updated_at'=>now()]);
        return response()->json($this->item(DB::table('cms_style_presets')->find($preset)));
    }
    public function destroy(int $preset): JsonResponse {
        abort_unless(DB::table('cms_style_presets')->where('id',$preset)->delete(),404);
        return response()->json(['deleted'=>true]);
    }
}
