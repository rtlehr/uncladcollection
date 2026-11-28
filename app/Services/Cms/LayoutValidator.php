<?php

namespace App\Services\Cms;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class LayoutValidator
{
    public function __construct(private readonly BlockRegistry $registry) {}

    public function validate(array $layout): array
    {
        $definitions = $this->registry->definitions();
        Validator::make(['layout' => $layout], [
            'layout' => ['required', 'array:schema_version,sections'],
            'layout.schema_version' => ['required', 'integer', 'in:1'],
            'layout.sections' => ['present', 'array', 'list', 'max:50'],
            'layout.sections.*' => ['required', 'array:id,columns,style,responsive,style_preset_id,shared_section_id'],
            'layout.sections.*.shared_section_id' => ['sometimes', 'required', 'integer', 'min:1'],
            'layout.sections.*.id' => ['required', 'uuid'],
            'layout.sections.*.style_preset_id' => ['sometimes', 'required', 'integer', 'min:1'],
            'layout.sections.*.columns' => ['required', 'array', 'list', 'min:1', 'max:4'],
            'layout.sections.*.columns.*' => ['required', 'array:id,width,blocks,style,responsive,style_preset_id'],
            'layout.sections.*.columns.*.id' => ['required', 'uuid'],
            'layout.sections.*.columns.*.style_preset_id' => ['sometimes', 'required', 'integer', 'min:1'],
            'layout.sections.*.columns.*.width' => ['required', 'integer', 'between:1,100'],
            'layout.sections.*.columns.*.blocks' => ['present', 'array', 'list', 'max:50'],
            'layout.sections.*.columns.*.blocks.*' => ['required', 'array:id,type,settings,style,responsive,style_preset_id'],
            'layout.sections.*.columns.*.blocks.*.id' => ['required', 'uuid'],
            'layout.sections.*.columns.*.blocks.*.style_preset_id' => ['sometimes', 'required', 'integer', 'min:1'],
            'layout.sections.*.columns.*.blocks.*.type' => ['required', 'string', \Illuminate\Validation\Rule::in(array_keys($definitions))],
            'layout.sections.*.columns.*.blocks.*.settings' => ['present', 'array'],
        ])->validate();

        $styles = new StyleValidator();
        $ids = [];
        $count = 0;
        $register = function (string $id, string $path) use (&$ids): void {
            $id = strtolower($id);
            if (isset($ids[$id])) {
                throw ValidationException::withMessages([$path => 'Layout IDs must be unique.']);
            }
            $ids[$id] = true;
        };
        foreach ($layout['sections'] as $si => $section) {
            $path = "layout.sections.$si";
            $register($section['id'], "$path.id");
            $styles->validate($section, $path);
            $styles->validateResponsive($section, $path, count($section['columns']));
            if (array_sum(array_column($section['columns'], 'width')) !== 100) {
                throw ValidationException::withMessages(["$path.columns" => 'Column widths must total 100 percent.']);
            }
            foreach ($section['columns'] as $ci => $column) {
                $cp = "$path.columns.$ci";
                $register($column['id'], "$cp.id");
                $styles->validate($column, $cp);
                $styles->validateResponsive($column, $cp);
                foreach ($column['blocks'] as $bi => $block) {
                    $bp = "$cp.blocks.$bi";
                    $register($block['id'], "$bp.id");
                    $styles->validate($block, $bp);
                    $styles->validateResponsive($block, $bp);
                    if (++$count > 500) {
                        throw ValidationException::withMessages(['layout.sections' => 'A page may contain at most 500 blocks.']);
                    }
                    $fields = $definitions[$block['type']]['fields'];
                    if (array_diff_key($block['settings'], $fields)) {
                        throw ValidationException::withMessages(["$bp.settings" => 'Unknown block setting.']);
                    }
                    $rules = [];
                    foreach ($fields as $key => $rule) {
                        $rules["$bp.settings.$key"] = $rule;
                    }
                    Validator::make(['layout' => $layout], $rules)->validate();
                    if ($block['type'] === 'rich_text') {
                        // A deliberately narrow subset; no links, media, styles or executable HTML.
                        $config = \HTMLPurifier_Config::createDefault();
                        $config->set('HTML.Allowed', 'p,br,strong,b,em,i,s,blockquote,ul,ol,li,h1,h2,h3,h4,h5,h6,code,pre,hr');
                        $config->set('Cache.DefinitionImpl', null);
                        $layout['sections'][$si]['columns'][$ci]['blocks'][$bi]['settings']['html'] = (new \HTMLPurifier($config))->purify((string) ($block['settings']['html'] ?? ''));
                    }
                }
            }
        }
        return app(LinkedStyleService::class)->resolve($layout, true);
    }
}
