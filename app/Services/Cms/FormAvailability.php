<?php
namespace App\Services\Cms;
use App\Models\CmsForm;
use App\Models\CmsFormVersion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
class FormAvailability {
    public function reason(CmsForm $form, CmsFormVersion $version, Request $request): ?string {
        $a=$version->definition['availability']??[];
        $today=now('UTC')->toDateString();
        if (!empty($a['opens_on']) && $today<$a['opens_on']) return 'This form is not open yet.';
        if (!empty($a['closes_on']) && $today>$a['closes_on']) return 'This form is closed.';
        if (isset($a['max_submissions']) && $form->accepted_submissions >= $a['max_submissions']) return 'This form has reached its submission limit.';
        if (!empty($a['verified_only']) && !$request->user()?->email_verified_at) return 'Sign in with a verified account to submit this form.';
        return null;
    }
    public function token(CmsForm $form, CmsFormVersion $version, Request $request): ?string {
        if (empty($version->definition['availability']['min_seconds'])) return null;
        return Crypt::encryptString(json_encode([$form->public_id,$version->revision,$request->session()->getId(),now()->timestamp],JSON_THROW_ON_ERROR));
    }
    public function checkToken(CmsForm $form, CmsFormVersion $version, Request $request, ?string $token): void {
        $min=(int)($version->definition['availability']['min_seconds']??0);
        if (!$min) return;
        $valid=false;
        try {
            $payload=json_decode(Crypt::decryptString($token??''),true,512,JSON_THROW_ON_ERROR);
            $age=now()->timestamp-($payload[3]??0);
            $valid=($payload[0]??null)===$form->public_id && ($payload[1]??null)===$version->revision && ($payload[2]??null)===$request->session()->getId() && $age >= $min && $age <= 7200;
        } catch (\Throwable $e) { /* Invalid or expired token. */ }
        if (!$valid) throw ValidationException::withMessages(['completion_token'=>'Please wait briefly before submitting, or reload this form if it has expired.']);
    }
}
