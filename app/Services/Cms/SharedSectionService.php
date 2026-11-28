<?php

namespace App\Services\Cms;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

/** Resolve a shared section into a page-local instance with stable child IDs. */
class SharedSectionService
{
    public function resolve(array $layout, bool $strict = false): array
    {
        $ids = array_unique(array_filter(array_column($layout['sections'], 'shared_section_id')));
        if (!$ids) return $layout;
        $templates = DB::table('cms_templates')->where('scope', 'section')->where('is_shared', true)
            ->whereIn('id', $ids)->get()->keyBy('id');
        foreach ($layout['sections'] as $i => $section) {
            if (!isset($section['shared_section_id'])) continue;
            $template = $templates->get((int) $section['shared_section_id']);
            if (!$template) {
                if ($strict) throw ValidationException::withMessages(["layout.sections.$i.shared_section_id" => 'Select a valid shared section or detach it.']);
                continue;
            }
            $source = json_decode($template->layout, true, 512, JSON_THROW_ON_ERROR)['sections'][0];
            $source['id'] = $section['id'];
            $source['shared_section_id'] = (int) $template->id;
            foreach ($source['columns'] as &$column) {
                $column['id'] = Uuid::uuid5($section['id'], 'column:'.$column['id'])->toString();
                foreach ($column['blocks'] as &$block) {
                    $block['id'] = Uuid::uuid5($section['id'], 'block:'.$block['id'])->toString();
                }
                unset($block);
            }
            unset($column);
            $layout['sections'][$i] = $source;
        }
        if ($strict) {
            $count = 0;
            foreach ($layout['sections'] as $section) foreach ($section['columns'] as $column) $count += count($column['blocks']);
            if ($count > 500) throw ValidationException::withMessages(['layout.sections' => 'A page may contain at most 500 blocks, including shared sections.']);
        }
        return $layout;
    }
}
