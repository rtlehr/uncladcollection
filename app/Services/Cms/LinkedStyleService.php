<?php

namespace App\Services\Cms;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Resolve shared styles without replacing content, visibility or column layout. */
class LinkedStyleService
{
    public function resolve(array $layout, bool $strict = false): array
    {
        $layout = app(SharedSectionService::class)->resolve($layout, $strict);
        $ids = [];
        $this->walk($layout, function (array &$node) use (&$ids): void {
            if (isset($node['style_preset_id'])) $ids[] = (int) $node['style_preset_id'];
        });
        if (!$ids) return $layout;

        $presets = DB::table('cms_style_presets')->where('is_shared', true)
            ->whereIn('id', array_unique($ids))->get()->keyBy('id');
        $this->walk($layout, function (array &$node, string $scope, string $path) use ($presets, $strict): void {
            if (!isset($node['style_preset_id'])) return;
            $id = (int) $node['style_preset_id'];
            $preset = $presets->get($id);
            if (!$preset || $preset->scope !== $scope) {
                if ($strict) throw ValidationException::withMessages(["$path.style_preset_id" => 'Select a valid shared style of the same design level, or detach the link.']);
                return; // Retain the saved style snapshot if a preset is missing out of band.
            }
            $design = json_decode($preset->design, true, 512, JSON_THROW_ON_ERROR);
            $node['style_preset_id'] = $id;
            $node['style'] = $design['desktop'];
            foreach (['tablet', 'mobile'] as $device) {
                $node['responsive'][$device]['style'] = $design[$device];
            }
        });
        return $layout;
    }

    private function walk(array &$layout, callable $visit): void
    {
        foreach ($layout['sections'] as $si => &$section) {
            $path = "layout.sections.$si";
            $visit($section, 'Section', $path);
            foreach ($section['columns'] as $ci => &$column) {
                $cp = "$path.columns.$ci";
                $visit($column, 'Column', $cp);
                foreach ($column['blocks'] as $bi => &$block) $visit($block, 'Block', "$cp.blocks.$bi");
                unset($block);
            }
            unset($column);
        }
        unset($section);
    }
}
