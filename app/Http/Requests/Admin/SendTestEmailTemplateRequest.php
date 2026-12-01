<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class SendTestEmailTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('manage_communications') === true;
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'email:rfc', 'max:255'],
            'draft' => ['sometimes', 'required', 'array:subject,preview_text,body_html,body_text'],
            'draft.subject' => ['required_with:draft', 'string', 'max:255'],
            'draft.preview_text' => ['nullable', 'string', 'max:255'],
            'draft.body_html' => ['required_with:draft', 'string', 'max:100000'],
            'draft.body_text' => ['nullable', 'string', 'max:100000'],
        ];
    }

    public function after(): array
    {
        return [function (\Illuminate\Validation\Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || ! $this->has('draft')) {
                return;
            }
            $problems = app(\App\Services\Communications\EmailTemplateRenderer::class)
                ->variableProblems($this->route('emailTemplate'), $this->input('draft'));
            if ($problems['missing'] || $problems['unknown']) {
                $validator->errors()->add('email', 'Resolve missing or unknown template variables before sending a test.');
            }
        }];
    }
}
