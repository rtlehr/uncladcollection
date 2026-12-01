<?php

namespace App\Http\Requests\Admin;

use App\Services\Communications\EmailTemplateRenderer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateEmailTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('manage_communications') === true;
    }

    public function rules(): array
    {
        return [
            'subject' => ['required', 'string', 'max:255'],
            'preview_text' => ['nullable', 'string', 'max:255'],
            'body_html' => ['required', 'string', 'max:100000'],
            'body_text' => ['nullable', 'string', 'max:100000'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $template = $this->route('emailTemplate');
            $problems = app(EmailTemplateRenderer::class)->variableProblems($template, $this->all());
            foreach ($problems['missing'] as $variable) {
                $validator->errors()->add('body_html', "The required variable {{ {$variable} }} must remain in this template.");
            }
            foreach ($problems['unknown'] as $variable) {
                $validator->errors()->add('body_html', "Unknown template variable {{ {$variable} }}.");
            }
        }];
    }
}
