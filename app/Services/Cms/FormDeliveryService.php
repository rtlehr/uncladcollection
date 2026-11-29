<?php
namespace App\Services\Cms;
use App\Models\CmsFormSubmission;
use App\Models\User;
use App\Services\MarketplaceFeatureService;
use App\Services\Support\SupportTicketService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
class FormDeliveryService {
    private function variables(CmsFormSubmission $s): array {
        return ['{reference}'=>(string)$s->id,'{form}'=>$s->version->definition['title'],'{site}'=>(string)config('app.name'),'{date}'=>$s->created_at->toDateTimeString()];
    }
    private function text(string $html):string {return html_entity_decode(strip_tags(preg_replace('/<\/?(?:p|br|li|h[1-6])\b[^>]*>/i',"\n",$html)),ENT_QUOTES|ENT_HTML5,'UTF-8');}
    private function attempt(CmsFormSubmission $s,string $kind,callable $action):void {
        $id=DB::table('cms_form_delivery_attempts')->insertGetId(['cms_form_submission_id'=>$s->id,'kind'=>$kind,'status'=>'pending','created_at'=>now(),'updated_at'=>now()]);
        try {$action();$status='sent';} catch (\Throwable $e) {$status='failed';}
        DB::table('cms_form_delivery_attempts')->where('id',$id)->update(['status'=>$status,'updated_at'=>now()]);
    }
    public function deliver(CmsFormSubmission $s):void {
        $s->loadMissing('version');$n=$s->version->definition['notifications']??[];$vars=$this->variables($s);
        foreach ($n['staff']??[] as $email) {
            $this->attempt($s,'staff',function()use($s,$n,$vars,$email){
                $body=strtr($this->text(($n['body']??'')?:'A new submission was received for {form}. Reference: {reference}.'),$vars)."\n".url('/admin/cms-forms/submissions/'.$s->id);
                Mail::raw($body,fn($m)=>$m->to($email)->subject(str_replace(["\r","\n"],' ',strtr(($n['subject']??'')?:'New form submission: {form}',$vars))));
            });
        }
        $email=$s->answers[$n['respondent_field']??'']??null;
        // Only acknowledge verified account addresses; never send submitted answers to an unverified address.
        $user=$s->user_id?User::find($s->user_id):null;
        if(is_string($email)&&$user?->email_verified_at&&strcasecmp($email,$user->email)===0 && RateLimiter::attempt('cms-form-ack:'.hash('sha256',strtolower($email)),3,fn()=>true,3600)) {
            $this->attempt($s,'respondent',function()use($n,$vars,$email){
                Mail::raw(strtr($this->text(($n['respondent_body']??'')?:'Thank you for your submission. Reference: {reference}.'),$vars),fn($m)=>$m->to($email)->subject(str_replace(["\r","\n"],' ',strtr(($n['respondent_subject']??'')?:'Submission received',$vars))));
            });
        }
        if(!empty($n['auto_ticket'])&&$user?->email_verified_at&&app(MarketplaceFeatureService::class)->enabled('support_tickets')) $this->attempt($s,'ticket',fn()=>$this->ticket($s));
    }
    public function ticket(CmsFormSubmission $s):int {
        abort_unless(app(MarketplaceFeatureService::class)->enabled('support_tickets'),404);
        return DB::transaction(function()use($s){
            $s=CmsFormSubmission::whereKey($s->id)->lockForUpdate()->firstOrFail();
            if($s->support_ticket_id)return $s->support_ticket_id;
            $user=$s->user_id?User::find($s->user_id):null;
            if(!$user?->email_verified_at)throw ValidationException::withMessages(['ticket'=>'Only submissions from verified accounts can be converted.']);
            // Do not copy potentially confidential answers into a customer-visible ticket.
            $ticket=app(SupportTicketService::class)->createForMember($user,['subject'=>'Form inquiry #'.$s->id,'description'=>'A website form submission was received. Reference #'.$s->id.'.']);
            $s->forceFill(['support_ticket_id'=>$ticket->id])->save();
            return $ticket->id;
        });
    }
}
