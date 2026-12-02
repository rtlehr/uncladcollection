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
        return ['{reference}'=>(string)$s->id,'{form}'=>$s->version->definition['title'],'{site}'=>marketplace_site_name(),'{date}'=>$s->created_at->toDateTimeString()];
    }
    private function text(string $html):string {return html_entity_decode(strip_tags(preg_replace('/<\/?(?:p|br|li|h[1-6])\b[^>]*>/i',"\n",$html)),ENT_QUOTES|ENT_HTML5,'UTF-8');}
    private function staffRecipients(CmsFormSubmission $s,array $n):array {
        $emails=$n['staff']??[];
        foreach($n['routes']??[] as $route) if(($s->answers[$route['field']]??null)===$route['value']) $emails[]=$route['email'];
        $result=[];
        foreach($emails as $email) $result[hash('sha256',strtolower($email))]=$email;
        return $result;
    }
    private function staffVariables(CmsFormSubmission $s):array {
        $vars=$this->variables($s);
        foreach($s->version->definition['fields'] as $field) {
            if(in_array($field['type'],['file','instructions'],true)) continue;
            $value=$s->answers[$field['id']]??null;
            $vars['{field:'.$field['id'].'}']=is_array($value)?implode(', ',$value):(is_bool($value)?($value?'Yes':'No'):(string)$value);
        }
        return $vars;
    }
    private function send(CmsFormSubmission $s,array $n,string $kind,string $email):void {
        $staff=$kind==='staff';
        $vars=$staff?$this->staffVariables($s):$this->variables($s);
        $subject=str_replace(["\r","\n"],' ',strtr(($n[$staff?'subject':'respondent_subject']??'')?:($staff?'New form submission: {form}':'Submission received'),$this->variables($s)));
        $template=($n[$staff?'body':'respondent_body']??'')?:($staff?'A new submission was received for {form}. Reference: {reference}.':'Thank you for your submission. Reference: {reference}.');
        $link=$staff?url('/admin/cms-forms/submissions/'.$s->id):null;
        $configure=fn($m)=>$m->to($email)->subject($subject);
        if(!empty($n['html_email'])) {
            // Allow formatting only, no remote images or user-controlled HTML attributes.
            $config=\HTMLPurifier_Config::createDefault();$config->set('Cache.DefinitionImpl',null);
            $config->set('HTML.Allowed','p,br,strong,b,em,i,u,s,blockquote,ul,ol,li,h1,h2,h3,h4,code,pre');
            $body=(new \HTMLPurifier($config))->purify($template);
            $body=strtr($body,array_map(fn($v)=>htmlspecialchars($v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'),$vars));
            if($link) $body.='<p><a href="'.htmlspecialchars($link,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'">View submission</a></p>';
            $text = strtr($this->text($template), $vars).($link ? "\n".$link : '');
            $rendered = new \App\Services\Communications\RenderedEmailTemplate('cms.form_notification', $subject, null, $body, $text);
            Mail::send(['html'=>'emails.templated','text'=>'emails.templated-text'], ['template'=>$rendered], $configure);
        } else {
            $body=strtr($this->text($template),$vars).($link?"\n".$link:'');
            Mail::raw($this->brandedText($body),$configure);
        }
    }
    private function brandedText(string $body): string {
        return $body."\n\n--\n".app(\App\Services\Communications\EmailBranding::class)->values()['footer'];
    }
    private function attempt(CmsFormSubmission $s,string $kind,callable $action,?string $recipientKey=null):void {
        $id=DB::table('cms_form_delivery_attempts')->insertGetId(['cms_form_submission_id'=>$s->id,'kind'=>$kind,'status'=>'pending','recipient_key'=>$recipientKey,'created_at'=>now(),'updated_at'=>now()]);
        $this->finish($id,$action);
    }
    private function finish(int $id,callable $action):void {
        try {$action();$kind=DB::table('cms_form_delivery_attempts')->where('id',$id)->value('kind');$status=$kind==='ticket'?'sent':$this->mailStatus();} catch (\Throwable $e) {$status='failed';}
        DB::table('cms_form_delivery_attempts')->where('id',$id)->update(['status'=>$status,'updated_at'=>now()]);
    }
    private function mailStatus():string {
        return match(app(\App\Services\Communications\EmailDeliverySafety::class)->policy()['mode']) {
            'redirect'=>'redirected', 'log','disabled'=>'suppressed', default=>'sent',
        };
    }
    public function deliver(CmsFormSubmission $s):void {
        $s->loadMissing('version');$n=$s->version->definition['notifications']??[];
        foreach($this->staffRecipients($s,$n) as $key=>$email) $this->attempt($s,'staff',fn()=>$this->send($s,$n,'staff',$email),$key);
        $email=$s->answers[$n['respondent_field']??'']??null;
        $user=$s->user_id?User::find($s->user_id):null;
        if(is_string($email)&&$user?->email_verified_at&&strcasecmp($email,$user->email)===0 && RateLimiter::attempt('cms-form-ack:'.hash('sha256',strtolower($email)),3,fn()=>true,3600)) {
            $this->attempt($s,'respondent',fn()=>$this->send($s,$n,'respondent',$email));
        }
        if(!empty($n['auto_ticket'])&&$user?->email_verified_at&&app(MarketplaceFeatureService::class)->enabled('support_tickets')) $this->attempt($s,'ticket',fn()=>$this->ticket($s));
    }
    // Durable outbox: called inside the submission transaction, before commit.
    public function enqueue(CmsFormSubmission $s,string $ip):void {
        $s->loadMissing('version');$n=$s->version->definition['notifications']??[];
        $add=function(string $kind,?string $key=null)use($s){
            DB::table('cms_form_delivery_attempts')->insert(['cms_form_submission_id'=>$s->id,'kind'=>$kind,'status'=>'pending','recipient_key'=>$key,'next_attempt_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        };
        foreach($this->staffRecipients($s,$n) as $key=>$email) $add('staff',$key);
        $email=$s->answers[$n['respondent_field']??'']??null;
        $user=$s->user_id?User::find($s->user_id):null;
        if(is_string($email)&&filter_var($email,FILTER_VALIDATE_EMAIL)) {
            $key=hash('sha256',strtolower($email));
            if($user?->email_verified_at&&strcasecmp($email,$user->email)===0) {
                if(RateLimiter::attempt('cms-form-ack:'.$key,3,fn()=>true,3600)) $add('respondent',$key);
            } elseif(!$s->user_id && config('cms-forms.guest_confirmations') && !empty($n['guest_confirmation']) && (int)($s->version->definition['availability']['min_seconds']??0)>=5) {
                // Installation-wide budget and recipient/IP limits; fail closed if the cache is unavailable.
                try {
                    $allowed=\Illuminate\Support\Facades\Cache::lock('cms-guest-ack-budget',10)->get(function()use($key,$ip){
                        $limits=['cms-guest-ack-global'=>30,'cms-guest-ack-email:'.$key=>1,'cms-guest-ack-ip:'.hash('sha256',$ip)=>3];
                        foreach($limits as $k=>$max) if(RateLimiter::tooManyAttempts($k,$max))return false;
                        foreach($limits as $k=>$max) RateLimiter::hit($k,3600);
                        return true;
                    });
                    if($allowed)$add('guest',$key);
                } catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning('CMS guest acknowledgment suppressed'); }
            }
        }
        if(!empty($n['auto_ticket'])&&$user?->email_verified_at&&app(MarketplaceFeatureService::class)->enabled('support_tickets')) $add('ticket');
    }
    public function processPending(int $limit=20):int {
        if(!app(MarketplaceFeatureService::class)->enabled('forms'))return 0;
        $ids=DB::table('cms_form_delivery_attempts')->where('status','pending')->whereNotNull('next_attempt_at')->where('next_attempt_at','<=',now())->orderBy('next_attempt_at')->orderBy('id')->limit($limit)->pluck('id');
        $count=0;
        foreach($ids as $id) {
            $attempt=DB::transaction(function()use($id){
                $a=DB::table('cms_form_delivery_attempts')->where('id',$id)->lockForUpdate()->first();
                if(!$a||$a->status!=='pending'||!$a->next_attempt_at||\Illuminate\Support\Carbon::parse($a->next_attempt_at)->isFuture())return null;
                DB::table('cms_form_delivery_attempts')->where('id',$id)->update(['status'=>'processing','updated_at'=>now()]);
                return $a;
            });
            if(!$attempt)continue;
            $count++;$status='sent';$next=null;$retries=$attempt->retry_count;
            try {
                $s=CmsFormSubmission::with('version')->findOrFail($attempt->cms_form_submission_id);$n=$s->version->definition['notifications']??[];
                if($attempt->kind==='staff') {
                    $email=$this->staffRecipients($s,$n)[$attempt->recipient_key]??null;
                    if(!$email)throw new \RuntimeException('Recipient missing');
                    $this->send($s,$n,'staff',$email);
                } elseif(in_array($attempt->kind,['respondent','guest'],true)) {
                    $email=$s->answers[$n['respondent_field']??'']??null;
                    if(!is_string($email)||!filter_var($email,FILTER_VALIDATE_EMAIL)||hash('sha256',strtolower($email))!==$attempt->recipient_key)throw new \RuntimeException('Recipient missing');
                    if($attempt->kind==='guest') {
                        if(!config('cms-forms.guest_confirmations')||empty($n['guest_confirmation'])||$s->user_id||$s->created_at->lt(now()->subHours(2))) {$status='cancelled';}
                        else Mail::raw('A website form was submitted using this email address. If you did not submit it, you can ignore this message.'."\n\n--\n".marketplace_site_name(),fn($m)=>$m->to($email)->subject('Website form acknowledgment'));
                    } else {
                        $user=$s->user_id?User::find($s->user_id):null;
                        if(!$user?->email_verified_at||strcasecmp($email,$user->email)!==0)$status='cancelled';
                        else $this->send($s,$n,'respondent',$email);
                    }
                } elseif($attempt->kind==='ticket') {$this->ticket($s);}
                else throw new \RuntimeException('Unknown delivery');
                if($status==='sent' && $attempt->kind!=='ticket') $status=$this->mailStatus();
            } catch (\Throwable $e) {
                $status='failed';
                if($attempt->kind==='staff'&&$retries<3) {
                    $next=now()->addMinutes([5,15,60][$retries]);$retries++;$status='pending';
                }
            }
            DB::table('cms_form_delivery_attempts')->where('id',$id)->where('status','processing')->update(['status'=>$status,'next_attempt_at'=>$next,'retry_count'=>$retries,'updated_at'=>now()]);
        }
        return $count;
    }
    public function retryStaff(CmsFormSubmission $s,int $id):void {
        // Only a failed, identified staff delivery can be retried. Claim it atomically.
        [$s,$n,$email]=DB::transaction(function()use($s,$id){
            $s=CmsFormSubmission::whereKey($s->id)->lockForUpdate()->firstOrFail();$s->load('version');
            $attempt=DB::table('cms_form_delivery_attempts')->where('cms_form_submission_id',$s->id)->where('id',$id)->lockForUpdate()->first();
            abort_unless($attempt,404);
            $n=$s->version->definition['notifications']??[];
            $email=$this->staffRecipients($s,$n)[$attempt->recipient_key??'']??null;
            if($attempt->kind!=='staff'||$attempt->status!=='failed'||$attempt->retry_count>=3||!$email) throw ValidationException::withMessages(['retry'=>'This delivery cannot be retried.']);
            DB::table('cms_form_delivery_attempts')->where('id',$id)->update(['status'=>'pending','retry_count'=>$attempt->retry_count+1,'updated_at'=>now()]);
            $s->touch();
            return [$s,$n,$email];
        });
        $this->finish($id,fn()=>$this->send($s,$n,'staff',$email));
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
