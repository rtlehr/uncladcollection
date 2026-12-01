<?php

namespace App\Services\Communications;

use App\Models\EmailTemplate;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

class EmailTemplateRenderer
{
    public function render(string $key, array $data = []): RenderedEmailTemplate
    {
        $data['site_name'] = marketplace_site_name();
        $definitions = config('communications.templates', []);
        $definition = is_array($definitions) ? ($definitions[$key] ?? null) : null;
        $template = Schema::hasTable('email_templates')
            ? EmailTemplate::query()->where('key', $key)->where('is_active', true)->first()
            : null;

        if (! $template && ! is_array($definition)) {
            throw new InvalidArgumentException("Unknown email template [{$key}].");
        }

        $subject = $template?->subject ?? $definition['subject'];
        $previewText = $template?->preview_text ?? ($definition['preview_text'] ?? null);
        $html = $template?->body_html ?? $definition['body_html'];
        $text = $template?->body_text ?? ($definition['body_text'] ?? strip_tags($html));
        $required = $template?->required_variables ?? ($definition['required_variables'] ?? []);

        foreach ($required as $variable) {
            if (! array_key_exists($variable, $data) || blank($data[$variable])) {
                throw new InvalidArgumentException("Email template [{$key}] requires [{$variable}].");
            }
        }

        return $this->renderDraft($key, [
            'subject' => $subject, 'preview_text' => $previewText,
            'body_html' => $html, 'body_text' => $text,
        ], $data);
    }

    /** Render editor content without looking up or modifying the saved template. */
    public function renderDraft(string $key, array $draft, array $data): RenderedEmailTemplate
    {
        $data['site_name'] = marketplace_site_name();
        $html = $draft['body_html'] ?? '';
        $definition = config('communications.templates', [])[$key] ?? [];
        $text = $draft['body_text'] ?? ($definition['body_text'] ?? strip_tags($html));
        $preview = $draft['preview_text'] ?? ($definition['preview_text'] ?? null);

        return new RenderedEmailTemplate(
            key: $key,
            subject: $this->replace($draft['subject'] ?? '', $data, false),
            previewText: $preview ? $this->replace($preview, $data, false) : null,
            html: $this->replace($html, $data, true),
            text: $this->replace($text, $data, false),
        );
    }

    public function variableProblems(EmailTemplate $template, array $draft): array
    {
        $present = $this->variablesIn(implode("\n", array_map(
            fn ($field) => is_string($draft[$field] ?? null) ? $draft[$field] : '',
            ['subject', 'preview_text', 'body_html', 'body_text'],
        )));
        $allowed = array_merge(['site_name'], $template->variables ?? [], $template->required_variables ?? []);

        return [
            'missing' => array_values(array_diff($template->required_variables ?? [], $present)),
            'unknown' => array_values(array_diff($present, $allowed)),
        ];
    }

    public function variablesIn(string $content): array
    {
        preg_match_all('/{{\s*([a-zA-Z0-9_.-]+)\s*}}/', $content, $matches);

        return collect($matches[1] ?? [])->unique()->values()->all();
    }

    private function replace(string $content, array $data, bool $escape): string
    {
        return preg_replace_callback('/{{\s*([a-zA-Z0-9_.-]+)\s*}}/', function (array $match) use ($data, $escape): string {
            $value = data_get($data, $match[1], '');
            $value = is_scalar($value) ? (string) $value : '';

            return $escape ? e($value) : $value;
        }, $content) ?? $content;
    }
}
