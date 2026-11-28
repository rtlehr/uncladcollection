<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivity;
use App\Services\Cms\StyleValidator;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CmsStylePresetController extends Controller
{
    private function item(object $row): array {
        return ['id'=>$row->id, 'name'=>$row->name, 'scope'=>$row->scope, 'is_shared'=>(bool)$row->is_shared, 'design'=>json_decode($row->design, true, 512, JSON_THROW_ON_ERROR)];
    }
    public function export(int $preset, \App\Services\Cms\DesignPortability $portability): JsonResponse {
        $row = DB::table('cms_style_presets')->find($preset);
        abort_unless($row, 404);
        return response()->json($portability->envelope('style', $this->item($row)));
    }
    public function import(Request $request, StyleValidator $validator, \App\Services\Cms\DesignPortability $portability): JsonResponse {
        $data = $request->validate(['package'=>['required','array'], 'name'=>['nullable','string','max:120']]);
        $item = $portability->unpack($data['package'], 'style');
        if (!empty($data['name'])) $item['name'] = $data['name'];
        $request->replace($item);
        return $this->store($request, $validator);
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
        return DB::transaction(function () use ($request, $preset, $validator) {
            $old = DB::table('cms_style_presets')->lockForUpdate()->find($preset);
            abort_unless($old,404);
            if ($old->is_shared) abort_unless($request->user()->hasPermission('publish_public_pages'),403);
            $data = $this->data($request,$validator,$preset);
            if ($old->is_shared && $old->scope !== $data['scope']) throw ValidationException::withMessages(['scope'=>'Shared styles cannot change design level.']);
            DB::table('cms_style_presets')->where('id',$preset)->update([...$data,'updated_at'=>now()]);
            $updated = DB::table('cms_style_presets')->find($preset);
            if ($old->is_shared) $this->audit($request, $updated, 'cms_shared_style_updated', $this->item($old), $this->item($updated));
            return response()->json($this->item($updated));
        }, 3);
    }
    public function share(Request $request, int $preset): JsonResponse {
        abort_unless($request->user()->hasPermission('publish_public_pages'),403);
        return DB::transaction(function () use ($request,$preset) {
            $old = DB::table('cms_style_presets')->lockForUpdate()->find($preset);
            abort_unless($old,404);
            if (!$old->is_shared) {
                DB::table('cms_style_presets')->where('id',$preset)->update(['is_shared'=>true,'updated_at'=>now()]);
                $updated = DB::table('cms_style_presets')->find($preset);
                $this->audit($request,$updated,'cms_style_shared',$this->item($old),$this->item($updated));
                return response()->json($this->item($updated));
            }
            return response()->json($this->item($old));
        }, 3);
    }
    public function destroy(int $preset): JsonResponse {
        return DB::transaction(function () use ($preset) {
            $row = DB::table('cms_style_presets')->lockForUpdate()->find($preset);
            abort_unless($row,404);
            if ($row->is_shared) throw ValidationException::withMessages(['preset'=>'Shared styles cannot be deleted because saved pages, templates or historical revisions may still reference them.']);
            DB::table('cms_style_presets')->where('id',$preset)->delete();
            return response()->json(['deleted'=>true]);
        }, 3);
    }
    private function audit(Request $request, object $row, string $action, array $before, array $after): void {
        AdminActivity::create([
            'user_id'=>$request->user()->id, 'subject_name'=>$row->name, 'action'=>$action,
            'field_name'=>'cms_style_preset:'.$row->id, 'old_value'=>json_encode($before, JSON_THROW_ON_ERROR),
            'new_value'=>json_encode($after, JSON_THROW_ON_ERROR), 'description'=>'Shared CMS style '.$row->name.' ('.$row->id.').',
        ]);
    }
}
