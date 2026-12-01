<?php
namespace App\Http\Controllers;

use App\Models\CmsForm;
use App\Services\Ai\CustomerAssistanceAccess;
use App\Services\Ai\FieldAssistanceService;
use App\Services\Cms\FormAvailability;
use App\Services\MarketplaceFeatureService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class CustomerFieldAssistanceController extends Controller
{
    public function support(Request $request, CustomerAssistanceAccess $access, FieldAssistanceService $assistant)
    {
        abort_unless(app(\App\Services\Ai\AiAdministrationSettings::class)->all()['support'] && app(MarketplaceFeatureService::class)->enabled('support_tickets') && $access->available($request),403);
        $data = $request->validate(['action'=>'required|in:rewrite,proofread,shorten','text'=>'required|string|max:4000','instructions'=>'nullable|string|max:1000']);
        $access->reserve($request);
        return $this->suggest($assistant, $data + ['field'=>'Support request description','administrator_instructions'=>'Clarify the problem without inventing details.']);
    }

    public function __invoke(Request $request, string $id, CustomerAssistanceAccess $access, FieldAssistanceService $assistant)
    {
        abort_unless(app(MarketplaceFeatureService::class)->enabled('forms') && $access->available($request), 403);
        $data = $request->validate([
            'revision'=>'required|integer', 'field_id'=>'required|uuid',
            'action'=>'required|in:generate,rewrite,proofread,shorten,expand',
            'text'=>'nullable|string|max:4000|required_unless:action,generate',
            'instructions'=>'nullable|string|max:1000|required_if:action,generate',
            'choices'=>'sometimes|array|max:50', 'choices.*'=>'nullable|string|max:150',
        ]);
        $form = CmsForm::where('public_id',$id)->whereNull('archived_at')->whereNotNull('published_revision')->firstOrFail();
        $version = $form->versions()->where('revision',$form->published_revision)->firstOrFail();
        abort_unless($version->revision === (int)$data['revision'],409);
        abort_if(app(FormAvailability::class)->reason($form,$version,$request),423);
        $visible = []; $choices = []; $target = null;
        foreach ($version->definition['fields'] as $field) {
            $condition = $field['condition'] ?? null;
            $visible[$field['id']] = !$condition || (($visible[$condition['field']] ?? false) && ($choices[$condition['field']] ?? null) === $condition['value']);
            $value = $data['choices'][$field['id']] ?? null;
            if ($visible[$field['id']] && in_array($field['type'],['select','radio'],true) && in_array($value,$field['options'],true)) $choices[$field['id']] = $value;
            if ($field['id'] === $data['field_id'] && $visible[$field['id']]) $target = $field;
        }
        abort_unless($target && in_array($target['type'],['text','textarea'],true) && in_array($data['action'],$target['ai_actions'] ?? [],true),403);
        $access->reserve($request);
        return $this->suggest($assistant, [
            'action'=>$data['action'], 'field'=>$target['label'], 'text'=>$data['text'] ?? '',
            'instructions'=>$data['instructions'] ?? '', 'administrator_instructions'=>$target['ai_instructions'] ?? '',
        ]);
    }

    private function suggest(FieldAssistanceService $assistant, array $data)
    {
        try {
            $result = $assistant->generate($data, FieldAssistanceService::CUSTOMER_FEATURE);
            return response()->json(['text'=>$result['text']])->header('Cache-Control','no-store');
        } catch (Throwable $e) {
            Log::warning('Customer field assistance failed.', ['exception_type'=>get_class($e)]);
            return response()->json(['message'=>'AI assistance is temporarily unavailable.'],503)->header('Cache-Control','no-store');
        }
    }
}
