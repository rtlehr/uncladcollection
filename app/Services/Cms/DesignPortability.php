<?php

namespace App\Services\Cms;

use Illuminate\Validation\ValidationException;

class DesignPortability
{
    public function detach(array $value): array
    {
        unset($value['style_preset_id'], $value['shared_section_id']);
        foreach ($value as &$child) {
            if (is_array($child)) $child = $this->detach($child);
        }
        unset($child);
        return $value;
    }

    public function envelope(string $kind, array $item): array
    {
        unset($item['id'], $item['is_shared']);
        return ['format'=>'cms-design','version'=>1,'kind'=>$kind,'item'=>$this->detach($item)];
    }

    public function unpack(array $package, string $kind): array
    {
        if (($package['format'] ?? null) !== 'cms-design' || ($package['version'] ?? null) !== 1 || ($package['kind'] ?? null) !== $kind || !is_array($package['item'] ?? null)) {
            throw ValidationException::withMessages(['package'=>'Select a compatible version 1 CMS '.$kind.' file.']);
        }
        $item = $package['item'];
        if ($this->detach($item) !== $item) {
            throw ValidationException::withMessages(['package'=>'Portable designs cannot contain installation-specific shared references. Export a new independent copy.']);
        }
        return array_intersect_key($item, array_flip($kind === 'template' ? ['name','scope','description','layout','category','tags'] : ['name','scope','design']));
    }
}
