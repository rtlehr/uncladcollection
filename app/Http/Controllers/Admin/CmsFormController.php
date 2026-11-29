<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\CmsForm;
use App\Services\Cms\FormDefinitionValidator;
use App\Services\AdminActivityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
class CmsFormController extends Controller
{
    public function index(Request $request)
    {
        return Inertia::render('Admin/Forms/Index', ['forms'=>CmsForm::orderBy('name')->get(), 'canViewSubmissions'=>$request->user()->hasPermission('view_cms_form_submissions'), 'canPublish'=>$request->user()->hasPermission('publish_cms_forms')]);
    }
    public function store(Request $request)
    {
        $name=$request->validate(['name'=>'required|string|max:150'])['name'];
        $form=DB::transaction(function () use ($name,$request) {
            $form=CmsForm::create(['name'=>$name,'public_id'=>(string)Str::uuid(),'revision'=>1]);
            $form->versions()->create(['revision'=>1,'definition'=>['title'=>$name,'instructions'=>'','success'=>'Thank you for your submission.','submit_label'=>'Submit','fields'=>[]],'created_by_user_id'=>$request->user()->id]);
            app(AdminActivityService::class)->log('cms_form_created',$form);
            return $form;
        });
        return redirect()->route('admin.cms-forms.edit',$form);
    }
    public function edit(Request $request,CmsForm $form)
    {
        return Inertia::render('Admin/Forms/Edit',['formRecord'=>$form,'definition'=>$form->versions()->where('revision',$form->revision)->firstOrFail()->definition,'types'=>FormDefinitionValidator::TYPES,'canPublish'=>$request->user()->hasPermission('publish_cms_forms'),'canUseAssetLibrary'=>$request->user()->hasPermission('manage_images') && app(\App\Services\MarketplaceFeatureService::class)->enabled('store')]);
    }
    public function update(Request $request,CmsForm $form,FormDefinitionValidator $validator)
    {
        $data=$request->validate(['revision'=>'required|integer|min:1','definition'=>'required|array']);
        $definition=$validator->validate($data['definition']);
        DB::transaction(function () use ($form,$data,$definition,$request) {
            $form=$this->locked($form,$data['revision']);
            abort_if($form->archived_at,409);
            $old=$form->versions()->where('revision',$form->revision)->firstOrFail()->definition;
            if (!$request->user()->hasPermission('publish_cms_forms')) {
                abort_unless(($definition['notifications']??[])===($old['notifications']??[]) && ($definition['availability']??[])===($old['availability']??[]),403);
            }
            $revision=$form->revision+1;
            $form->versions()->create(['revision'=>$revision,'definition'=>$definition,'created_by_user_id'=>$request->user()->id]);
            $form->update(['revision'=>$revision,'name'=>$definition['title']]);
            app(AdminActivityService::class)->log('cms_form_saved',$form,newValue:$revision);
        });
        return back()->with('success','Form draft saved.');
    }
    public function publication(Request $request,CmsForm $form)
    {
        abort_unless($request->user()->hasPermission('publish_cms_forms'),403);
        $data=$request->validate(['revision'=>'required|integer|min:1','action'=>'required|in:publish,unpublish,archive,restore']);
        DB::transaction(function () use ($form,$data,$request) {
            $form=$this->locked($form,$data['revision']);
            $action=$data['action'];
            if ($action==='publish') {
                abort_if($form->archived_at,409);
                $definition=$form->versions()->where('revision',$form->revision)->firstOrFail()->definition;
                if (!collect($definition['fields'])->contains(fn($f)=>$f['type']!=='instructions')) throw ValidationException::withMessages(['publication'=>'Add at least one input field before publishing.']);
                if (!empty($definition['notifications']['auto_ticket'])) abort_unless($request->user()->hasPermission('manage_support_tickets'),403);
                $form->published_revision=$form->revision;
            } elseif ($action==='archive') { $form->archived_at=now(); $form->published_revision=null; }
            elseif ($action==='restore') { $form->archived_at=null; }
            else $form->published_revision=null;
            $form->save();
            app(AdminActivityService::class)->log('cms_form_'.$action,$form,newValue:$form->published_revision);
        });
        return back()->with('success','Form status updated.');
    }
    public function duplicate(Request $request,CmsForm $form)
    {
        $copy=DB::transaction(function () use ($request,$form) {
            $form=CmsForm::whereKey($form->id)->lockForUpdate()->firstOrFail();
            $definition=$form->versions()->where('revision',$form->revision)->firstOrFail()->definition;
            unset($definition['notifications'],$definition['availability']);
            $definition['title']=Str::limit($definition['title'],140,'').' (copy)';
            $ids=[];
            foreach ($definition['fields'] as &$field) { $old=$field['id']; $field['id']=(string)Str::uuid(); $ids[$old]=$field['id']; }
            unset($field);
            foreach ($definition['fields'] as &$field) if (!empty($field['condition'])) $field['condition']['field']=$ids[$field['condition']['field']];
            unset($field);
            $copy=CmsForm::create(['name'=>$definition['title'],'public_id'=>(string)Str::uuid(),'revision'=>1]);
            $copy->versions()->create(['revision'=>1,'definition'=>$definition,'created_by_user_id'=>$request->user()->id]);
            app(AdminActivityService::class)->log('cms_form_duplicated',$copy);
            return $copy;
        });
        return redirect()->route('admin.cms-forms.edit',$copy);
    }
    private function locked(CmsForm $form,int $revision): CmsForm
    {
        $form=CmsForm::whereKey($form->id)->lockForUpdate()->firstOrFail();
        if ($form->revision!==$revision) throw ValidationException::withMessages(['revision'=>'This form changed elsewhere. Reload before continuing.']);
        return $form;
    }
}
