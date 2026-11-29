<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\CmsForm;
use App\Models\CmsFormSubmission;
use App\Services\AdminActivityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
class CmsFormSubmissionController extends Controller {
    private const STATUSES=['new','in_progress','completed','archived'];
    private function filters(Request $request): array {
        return $request->validate(['form'=>'nullable|integer|exists:cms_forms,id','status'=>'nullable|in:new,in_progress,completed,archived','unread'=>'nullable|boolean','from'=>'nullable|date_format:Y-m-d','to'=>['nullable','date_format:Y-m-d',...($request->filled('from')?['after_or_equal:from']:[])],'q'=>'nullable|string|max:150']);
    }
    private function query(array $f) {
        return CmsFormSubmission::query()->join('cms_form_versions as v','v.id','=','cms_form_submissions.cms_form_version_id')->join('cms_forms as f','f.id','=','v.cms_form_id')
            ->select('cms_form_submissions.*','f.name as form_name','v.revision as form_revision')
            ->when($f['form']??null,fn($q,$id)=>$q->where('f.id',$id))
            ->when($f['status']??null,fn($q,$status)=>$q->where('cms_form_submissions.status',$status))
            ->when($f['unread']??false,fn($q)=>$q->whereNull('cms_form_submissions.read_at'))
            ->when($f['from']??null,fn($q,$date)=>$q->whereDate('cms_form_submissions.created_at','>=',$date))
            ->when($f['to']??null,fn($q,$date)=>$q->whereDate('cms_form_submissions.created_at','<=',$date))
            ->when($f['q']??null,fn($q,$term)=>$q->where(fn($q)=>$q->where('f.name','like','%'.$term.'%')->orWhere('cms_form_submissions.answers','like','%'.$term.'%')));
    }
    private function permissions(Request $r): array {return ['canManage'=>$r->user()->hasPermission('manage_cms_form_submissions'),'canExport'=>$r->user()->hasPermission('export_cms_form_submissions')];}
    public function index(Request $r) {
        $f=$this->filters($r);
        $query=$this->query($f);
        $rows=$query->orderByDesc('cms_form_submissions.id')->paginate(25)->withQueryString()->through(fn($s)=>$s->only(['id','form_name','form_revision','status','read_at','created_at']));
        return Inertia::render('Admin/Forms/Submissions',['submissions'=>$rows,'filters'=>$f,'forms'=>CmsForm::orderBy('name')->get(['id','name']),'statuses'=>self::STATUSES]+$this->permissions($r))->toResponse($r)->header('Cache-Control','private, no-store');
    }
    private function answers(CmsFormSubmission $s): array {
        $fields=$s->version->definition['fields'];$answers=$s->answers??[];
        return array_values(array_map(fn($f)=>['id'=>$f['id'],'label'=>$f['label'],'type'=>$f['type'],'value'=>$answers[$f['id']]??null],array_filter($fields,fn($f)=>$f['type']!=='instructions')));
    }
    public function show(Request $r,CmsFormSubmission $submission) {
        $submission->load('version');
        $notes=DB::table('cms_form_submission_notes as n')->leftJoin('users as u','u.id','=','n.user_id')->where('n.cms_form_submission_id',$submission->id)->orderByDesc('n.id')->get(['n.id','n.body','n.created_at','u.name as author']);
        return Inertia::render('Admin/Forms/SubmissionDetail',['submission'=>$submission->only(['id','status','read_at','created_at']),'title'=>$submission->version->definition['title'],'revision'=>$submission->version->revision,'formId'=>$submission->version->cms_form_id,'answers'=>$this->answers($submission),'notes'=>$notes,'attachments'=>DB::table('cms_form_attachments')->where('cms_form_submission_id',$submission->id)->get(['id','field_id','name','size']),'deliveryAttempts'=>DB::table('cms_form_delivery_attempts')->where('cms_form_submission_id',$submission->id)->get(['id','kind','status','created_at','updated_at','retry_count','recipient_key','next_attempt_at'])->map(fn($a)=>['id'=>$a->id,'kind'=>$a->kind,'status'=>$a->status,'created_at'=>$a->created_at,'updated_at'=>$a->updated_at,'retry_count'=>$a->retry_count,'next_attempt_at'=>$a->next_attempt_at,'can_retry'=>$a->kind==='staff'&&$a->status==='failed'&&$a->recipient_key!==null&&$a->retry_count<3]),'ticketId'=>$submission->support_ticket_id,'canTicket'=>$r->user()->hasPermission('manage_cms_form_submissions')&&$r->user()->hasPermission('manage_support_tickets')&&app(\App\Services\MarketplaceFeatureService::class)->enabled('support_tickets')&&$submission->user_id&&(\App\Models\User::find($submission->user_id)?->email_verified_at!==null),'statuses'=>self::STATUSES]+$this->permissions($r))->toResponse($r)->header('Cache-Control','private, no-store');
    }
    public function attachment(Request $r,CmsFormSubmission $submission,int $attachment) {
        $file=DB::table('cms_form_attachments')->where('cms_form_submission_id',$submission->id)->where('id',$attachment)->first();
        abort_unless($file,404);
        $disk=\Illuminate\Support\Facades\Storage::disk('cms-form-attachments');
        abort_unless($disk->exists($file->path),404);
        app(AdminActivityService::class)->log('cms_submission_attachment_download',$submission,newValue:$file->id);
        return $disk->download($file->path,$file->name,['Content-Type'=>'application/octet-stream','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }
    public function update(Request $r,CmsFormSubmission $submission) {
        $data=$r->validate(['status'=>'sometimes|required|in:new,in_progress,completed,archived','read'=>'sometimes|required|boolean']);
        DB::transaction(function() use($submission,$data){
            $s=CmsFormSubmission::whereKey($submission->id)->lockForUpdate()->firstOrFail();
            if(isset($data['status']) && $s->status!==$data['status']){ $old=$s->status;$s->status=$data['status'];app(AdminActivityService::class)->log('cms_submission_status_changed',$s,'status',$old,$s->status); }
            if(array_key_exists('read',$data) && ($s->read_at!==null)!==(bool)$data['read']){ $s->read_at=$data['read']?now():null;app(AdminActivityService::class)->log('cms_submission_read_changed',$s,newValue:(bool)$data['read']); }
            $s->save();
        });
        return back()->with('success','Submission updated.');
    }
    public function note(Request $r,CmsFormSubmission $submission) {
        $data=$r->validate(['body'=>'required|string|max:5000']);
        DB::transaction(function() use($r,$submission,$data){
            CmsFormSubmission::whereKey($submission->id)->lockForUpdate()->firstOrFail();
            DB::table('cms_form_submissions')->where('id',$submission->id)->update(['updated_at'=>now()]);
            DB::table('cms_form_submission_notes')->insert(['cms_form_submission_id'=>$submission->id,'user_id'=>$r->user()->id,'body'=>$data['body'],'created_at'=>now(),'updated_at'=>now()]);
            app(AdminActivityService::class)->log('cms_submission_note_added',$submission);
        });
        return back()->with('success','Note added.');
    }
    private function cell(mixed $value): string {
        $value=is_array($value)?json_encode($value,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES): (is_bool($value)?($value?'Yes':'No'):(string)$value);
        // Spreadsheet formula injection protection, including leading whitespace/control characters.
        return preg_match('/^[\s\x00-\x1f]*[=+@-]|^[\t\r\n]/u',$value)?"'".$value:$value;
    }
    public function retryDelivery(Request $r,CmsFormSubmission $submission,int $attempt) {
        app(\App\Services\Cms\FormDeliveryService::class)->retryStaff($submission,$attempt);
        app(AdminActivityService::class)->log('cms_submission_delivery_retry',$submission,newValue:$attempt);
        return back()->with('success','Delivery retry completed. Check delivery history for the result.');
    }
    public function ticket(Request $r,CmsFormSubmission $submission) {
        abort_unless($r->user()->hasPermission('manage_support_tickets'),403);
        $id=app(\App\Services\Cms\FormDeliveryService::class)->ticket($submission);
        app(AdminActivityService::class)->log('cms_submission_ticket_linked',$submission,newValue:$id);
        return back()->with('success','Support ticket linked.');
    }
    public function excel(Request $r) {
        $query=$this->query($this->filters($r));
        app(AdminActivityService::class)->log('cms_submission_export',description:'Filtered Excel export requested.');
        $rows=(function()use($query){
            yield ['Submission ID','Form','Revision','Submitted at','Status','Field ID','Field label','Answer'];
            foreach($query->with('version')->lazyById(200,'cms_form_submissions.id','id') as $s) foreach($this->answers($s) as $a) yield [$s->id,$s->version->definition['title'],$s->form_revision,$s->created_at->toDateTimeString(),$s->status,$a['id'],$a['label'],$a['value']];
        })();
        $path=app(\App\Services\Cms\SubmissionWorkbook::class)->create($rows);
        return response()->download($path,'form-submissions.xlsx',['Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','Cache-Control'=>'private, no-store'])->deleteFileAfterSend(true);
    }
    public function export(Request $r) {
        $f=$this->filters($r);$query=$this->query($f);
        app(AdminActivityService::class)->log('cms_submission_export',description:'Filtered CSV export requested.');
        return response()->streamDownload(function() use($query){
            $out=fopen('php://output','w');
            fwrite($out,"\xEF\xBB\xBF");
            fputcsv($out,['Submission ID','Form','Revision','Submitted at','Status','Field ID','Field label','Answer'],',','"','');
            $query->with('version')->chunkById(200,function($rows) use($out){foreach($rows as $s){foreach($this->answers($s) as $a){fputcsv($out,array_map(fn($v)=>$this->cell($v),[$s->id,$s->version->definition['title'],$s->form_revision,$s->created_at->toDateTimeString(),$s->status,$a['id'],$a['label'],$a['value']]),',','"','');}}},'cms_form_submissions.id','id');
            fclose($out);
        },'form-submissions.csv',['Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'private, no-store']);
    }
}
