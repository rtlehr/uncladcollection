<?php
namespace App\Http\Controllers;
use App\Models\CmsForm;
use App\Services\MarketplaceFeatureService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
class CmsPublicFormController extends Controller
{
    private function enabled(): void { abort_unless(app(MarketplaceFeatureService::class)->enabled('forms'),404); }
    public function catalog(Request $request) {
        $this->enabled();
        abort_unless($request->user()?->hasPermission('manage_cms_forms') || $request->user()?->hasPermission('manage_public_pages'),403);
        return response()->json(CmsForm::whereNull('archived_at')->whereNotNull('published_revision')->orderBy('name')->get(['public_id','name']))->header('Cache-Control','no-store');
    }
    private function version(CmsForm $form) {
        abort_if($form->archived_at || !$form->published_revision,404);
        return $form->versions()->where('revision',$form->published_revision)->firstOrFail();
    }
    public function show(Request $request,string $id) {
        $this->enabled();
        $form=CmsForm::where('public_id',$id)->firstOrFail();
        $v=$this->version($form);
        $availability=app(\App\Services\Cms\FormAvailability::class);
        return response()->json(['ai_available'=>app(\App\Services\Ai\CustomerAssistanceAccess::class)->available($request),'revision'=>$v->revision,'definition'=>\Illuminate\Support\Arr::except($v->definition,['notifications','availability']),'unavailable_reason'=>$availability->reason($form,$v,$request),'completion_token'=>$availability->token($form,$v,$request)])->header('Cache-Control','no-store');
    }
    public function store(Request $request,string $id) {
        $this->enabled();
        if ($request->isMethod('post') && str_starts_with((string)$request->header('Content-Type'),'multipart/form-data')) {
            $raw=$request->input('answers');
            $request->merge(['answers'=>is_string($raw)?json_decode($raw,true):$raw]);
        }
        $data=$request->validate(['revision'=>'required|integer','answers'=>'present|array|max:50','website'=>'nullable|string|max:200','attachments'=>'sometimes|array|max:50','completion_token'=>'nullable|string|max:2048']);
        if (trim($data['website'] ?? '') !== '') throw ValidationException::withMessages(['website'=>'Submission could not be accepted.']);
        $stored=[];
        try { return DB::transaction(function() use ($request,$id,$data,&$stored) {
            $form=CmsForm::where('public_id',$id)->lockForUpdate()->firstOrFail();
            $v=$this->version($form);
            abort_unless($v->revision===(int)$data['revision'],409,'Form changed. Reload and try again.');
            $availability=app(\App\Services\Cms\FormAvailability::class);
            if ($reason=$availability->reason($form,$v,$request)) abort(423,$reason);
            $availability->checkToken($form,$v,$request,$data['completion_token']??null);
            $rules=[];
            $visible=[];
            $known=[];
            foreach ($v->definition['fields'] as $f) {
                $condition=$f['condition']??null;
                $visible[$f['id']]=$condition===null || (($visible[$condition['field']]??false) && ($data['answers'][$condition['field']]??null)===$condition['value']);
                if (!in_array($f['type'],['instructions','file'],true)) $known[]=$f['id'];
            }
            if(array_diff(array_keys($data['answers']),$known)) throw ValidationException::withMessages(['answers'=>'Unknown field.']);
            $data['answers']=array_filter($data['answers'],fn($key)=>$visible[$key]??false,ARRAY_FILTER_USE_KEY);
            $fileFields=[];
            foreach ($v->definition['fields'] as $f) {
                if ($f['type']==='file') { if ($visible[$f['id']]) $fileFields[$f['id']]=$f; continue; }
                if ($f['type']==='instructions' || !$visible[$f['id']]) continue;
                $key='answers.'.$f['id'];
                $base=[$f['required']?'required':'nullable'];
                $rules[$key]=array_merge($base,match($f['type']) {
                    'email'=>['string','email','max:254'], 'number'=>['numeric'], 'date'=>['date_format:Y-m-d'], 'time'=>['date_format:H:i'], 'url'=>['string','url:http,https','max:2000'],
                    'select','radio'=>['string',Rule::in($f['options'])], 'checkboxes'=>['array','max:50'], 'consent'=>$f['required']?['accepted']:['boolean'], 'textarea'=>['string','max:10000'], default=>['string','max:2000'],
                });
                foreach (['min_length'=>'min','max_length'=>'max','min_value'=>'min','max_value'=>'max'] as $setting=>$rule) {
                    if (isset($f[$setting])) $rules[$key][]=$rule.':'.$f[$setting];
                }
                if ($f['type']==='checkboxes') $rules[$key.'.*']=['string','distinct',Rule::in($f['options'])];
            }
            $allowed=array_map(fn($key)=>substr($key,8),array_filter(array_keys($rules),fn($key)=>!str_ends_with($key,'.*')));
            if(array_diff(array_keys($data['answers']),$allowed)) throw ValidationException::withMessages(['answers'=>'Unknown field.']);
            $answers=Validator::make($data,$rules)->validate()['answers']??[];
            $uploads=$request->allFiles()['attachments']??[];
            if (array_diff(array_keys($uploads),array_keys($fileFields))) throw ValidationException::withMessages(['attachments'=>'Unknown or hidden upload field.']);
            $fileRules=[];
            foreach ($fileFields as $key=>$f) {
                $types=$f['file_types']??['jpg','png','pdf'];
                $extensions=array_values(array_unique(array_merge($types,in_array('jpg',$types,true)?['jpeg']:[])));
                $fileRules['attachments.'.$key]=[$f['required']?'required':'nullable','array','min:1','max:'.($f['file_max_count']??1)];
                $fileRules['attachments.'.$key.'.*']=['required','file','mimes:'.implode(',',$extensions),'extensions:'.implode(',',$extensions),'max:'.(1024*($f['file_max_mb']??5))];
            }
            // Validate all request values, not only successful UploadedFile instances.
            $validated=Validator::make(['attachments'=>$request->all()['attachments']??[]],$fileRules)->validate();
            $uploads=$validated['attachments']??[];
            if (array_diff(array_keys($request->all()['attachments']??[]),array_keys($fileFields))) throw ValidationException::withMessages(['attachments'=>'Unknown or hidden upload field.']);
            $bytes=0;$count=0;
            foreach ($uploads as $files) foreach ($files??[] as $file) { $bytes+=$file->getSize(); $count++; }
            if ($bytes>20*1024*1024 || $count>10) throw ValidationException::withMessages(['attachments'=>'Maximum 10 attachments and 20 MB total.']);
            foreach ($uploads as $key=>$files) {
                foreach ($files??[] as $file) {
                    $name=basename(str_replace('\\','/',$file->getClientOriginalName()));
                    $name=preg_replace('/[^a-zA-Z0-9._ -]/','_',$name);
                    $answers[$key][]=substr($name,0,200);
                }
            }
            $submissionId=DB::table('cms_form_submissions')->insertGetId(['cms_form_version_id'=>$v->id,'user_id'=>$request->user()?->id,'answers'=>json_encode($answers,JSON_THROW_ON_ERROR),'created_at'=>now(),'updated_at'=>now()]);
            foreach ($uploads as $key=>$files) foreach ($files??[] as $index=>$file) {
                $path=$submissionId.'/'.(string)\Illuminate\Support\Str::uuid();
                $stored[]=$path;
                $written = \Illuminate\Support\Facades\Storage::disk('cms-form-attachments')->putFileAs((string)$submissionId,$file,basename($path));
                abort_unless($written === $path, 503, 'Attachment storage is temporarily unavailable. Please try again.');
                DB::table('cms_form_attachments')->insert(['cms_form_submission_id'=>$submissionId,'field_id'=>$key,'name'=>$answers[$key][$index],'path'=>$path,'size'=>$file->getSize(),'mime'=>$file->getMimeType(),'created_at'=>now(),'updated_at'=>now()]);
            }
            $form->increment('accepted_submissions');
            if (config('cms-forms.background_delivery')) {
                app(\App\Services\Cms\FormDeliveryService::class)->enqueue(\App\Models\CmsFormSubmission::findOrFail($submissionId), (string)$request->ip());
            } else DB::afterCommit(function()use($submissionId){
                try {app(\App\Services\Cms\FormDeliveryService::class)->deliver(\App\Models\CmsFormSubmission::findOrFail($submissionId));}
                catch (\Throwable $e) {\Illuminate\Support\Facades\Log::warning('CMS form delivery failed',['submission_id'=>$submissionId]);}
            });
            return response()->json(['success'=>$v->definition['success']],201);
        }); } catch (\Throwable $e) {
            foreach ($stored as $path) { try { \Illuminate\Support\Facades\Storage::disk('cms-form-attachments')->delete($path); } catch (\Throwable $cleanup) { \Illuminate\Support\Facades\Log::warning('CMS attachment cleanup failed'); } }
            throw $e;
        }
    }
}
