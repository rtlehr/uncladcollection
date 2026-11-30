<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiFeatureAssignment;
use App\Services\Ai\FieldAssistanceService;
use App\Services\MarketplaceFeatureService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Throwable;

class FieldAssistanceController extends Controller
{
    public function __invoke(Request $request, MarketplaceFeatureService $features, FieldAssistanceService $assistant): JsonResponse
    {
        abort_unless($features->enabled('ai_integration') && $features->enabled('ai_content_studio'), 403);
        $data = $request->validate([
            'action' => ['required', Rule::in(array_keys(FieldAssistanceService::ACTIONS))],
            'field' => ['nullable', 'string', 'max:150'],
            'text' => ['nullable', 'string', 'max:12000', 'required_unless:action,generate,image_prompt'],
            'instructions' => ['nullable', 'string', 'max:2000', 'required_if:action,generate,image_prompt'],
        ]);
        if (! AiFeatureAssignment::query()->where('feature', FieldAssistanceService::FEATURE)->whereHas('primaryProvider')->exists()) {
            return response()->json(['message' => 'Configure a provider for reusable field assistance in AI Providers first.'], 409);
        }
        try {
            return response()->json($assistant->generate($data))->header('Cache-Control', 'no-store');
        } catch (Throwable $exception) {
            // Do not log source text, provider response bodies, credentials or URLs.
            Log::warning('Field assistance request failed.', ['user_id' => $request->user()->id, 'exception_type' => get_class($exception)]);
            return response()->json(['message' => 'AI assistance is temporarily unavailable. Your original text has not changed.'], 503)->header('Cache-Control', 'no-store');
        }
    }
}
