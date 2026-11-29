<?php
namespace App\Services\Cms;
use App\Models\CmsFormSubmission;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
class FormRetention {
    private function eligible(CmsFormSubmission $s): bool {
        $days=(int)($s->version->definition['availability']['retention_days']??0);
        return $days>=30 && $days<=3650 && $s->status==='archived' && !$s->support_ticket_id && $s->updated_at && $s->updated_at->lte(now()->subDays($days)) && $s->created_at->lte(now()->subDays($days)) && !DB::table('cms_form_delivery_attempts')->where('cms_form_submission_id',$s->id)->whereIn('status',['pending','processing'])->exists();
    }
    public function run(bool $apply=false): array {
        $result=['eligible'=>0,'deleted'=>0,'failed'=>0];
        CmsFormSubmission::where('status','archived')->whereNull('support_ticket_id')->where('updated_at','<=',now()->subDays(30))->with('version')->chunkById(100,function($rows)use($apply,&$result){
            foreach ($rows as $row) {
                if (!$this->eligible($row)) continue;
                $result['eligible']++;
                if (!$apply) continue;
                try {
                    $deleted=DB::transaction(function()use($row){
                        $s=CmsFormSubmission::whereKey($row->id)->lockForUpdate()->first();
                        if (!$s || !$this->eligible($s)) return false;
                        $attachments=DB::table('cms_form_attachments')->where('cms_form_submission_id',$s->id);
                        $disk=Storage::disk('cms-form-attachments');
                        foreach ($attachments->get() as $file) {
                            if ($disk->exists($file->path) && !$disk->delete($file->path)) throw new \RuntimeException('Attachment removal failed.');
                        }
                        $attachments->delete();
                        $s->delete(); // Notes and delivery attempts cascade; the lifetime counter is not decremented.
                        return true;
                    });
                    if ($deleted) { $result['deleted']++; Log::info('CMS submission retention removed archived submission',['submission_id'=>$row->id]); }
                } catch (\Throwable $e) { $result['failed']++; Log::warning('CMS submission retention failed',['submission_id'=>$row->id]); }
            }
        });
        return $result;
    }
}
