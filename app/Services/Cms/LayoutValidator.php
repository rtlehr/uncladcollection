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
                    if ($block['type'] === 'external_embed') {
                        $settings = $block['settings'];
                        $provider = config('cms-embeds.'.$settings['provider']);
                        if (filled($settings['url']) && (!$provider || !preg_match('~\A'.$provider['pattern'].'\z~D', $settings['url']))) {
                            throw ValidationException::withMessages(["$bp.settings.url"=>'Enter a supported HTTPS URL for the selected provider.']);
                        }
                    }
                    if ($block['type'] === 'resources') {
                        Validator::make(['documents'=>json_decode($block['settings']['items'],true)], [
                            'documents'=>['present','array','list','max:30'], 'documents.*'=>['required','uuid','distinct'],
                        ])->validate();
                    }
                    if ($block['type'] === 'locations') {
                        $locations=json_decode($block['settings']['items'],true);
                        Validator::make(['locations'=>$locations], [
                            'locations'=>['present','array','list','max:20'],
                            'locations.*'=>['required','array:name,address,latitude,longitude,phone,hours,description'],
                            'locations.*.name'=>['required','string','max:200'],
                            'locations.*.address'=>['present','nullable','string','max:500'],
                            'locations.*.latitude'=>['present','nullable','numeric','between:-85,85'],
                            'locations.*.longitude'=>['present','nullable','numeric','between:-180,180'],
                            'locations.*.phone'=>['present','nullable','string','max:100'],
                            'locations.*.hours'=>['present','nullable','string','max:500'],
                            'locations.*.description'=>['present','nullable','string','max:1000'],
                        ])->validate();
                        foreach ($locations as $location) {
                            if (filled($location['latitude']) !== filled($location['longitude']) || (!filled($location['address']) && !filled($location['latitude']))) {
                                throw ValidationException::withMessages(["$bp.settings.items"=>'Provide an address or both coordinates.']);
                            }
                        }
                    }
                    if ($block['type'] === 'events') {
                        $events = json_decode($block['settings']['items'], true);
                        Validator::make(['events'=>$events], [
                            'events'=>['present','array','list','max:30'],
                            'events.*'=>['required','array:title,description,start,end,offset,location,src,alt,button_label,button_url'],
                            'events.*.title'=>['required','string','max:200'],
                            'events.*.description'=>['present','nullable','string','max:2000'],
                            'events.*.start'=>['required','date_format:Y-m-d\TH:i'],
                            'events.*.end'=>['present','nullable','date_format:Y-m-d\TH:i'],
                            'events.*.offset'=>$definitions['countdown']['fields']['offset'],
                            'events.*.location'=>['present','nullable','string','max:300'],
                            'events.*.src'=>$definitions['image']['fields']['src'],
                            'events.*.alt'=>['present','nullable','string','max:500'],
                            'events.*.button_label'=>['present','nullable','string','max:120'],
                            'events.*.button_url'=>$definitions['image']['fields']['src'],
                        ])->validate();
                        foreach ($events as $event) {
                            $offset=$event['offset'];
                            $minutes=((int) substr($offset,1,2)*60+(int) substr($offset,4,2))*($offset[0]==='-'?-1:1);
                            if ($minutes < -720 || $minutes > 840 || (int) substr($event['start'],0,4)<1970 || (filled($event['end']) && $event['end'] < $event['start'])) {
                                throw ValidationException::withMessages(["$bp.settings.items"=>'Choose valid event dates and UTC offset; end must not precede start.']);
                            }
                            if (filled($event['button_label']) !== filled($event['button_url'])) {
                                throw ValidationException::withMessages(["$bp.settings.items"=>'Provide both button label and URL, or neither.']);
                            }
                        }
                    }
                    if ($block['type'] === 'countdown') {
                        $settings = $block['settings'];
                        $offset = $settings['offset'];
                        $minutes = ((int) substr($offset, 1, 2) * 60 + (int) substr($offset, 4, 2)) * ($offset[0] === '-' ? -1 : 1);
                        if ($minutes < -720 || $minutes > 840) {
                            throw ValidationException::withMessages(["$bp.settings.offset" => 'Choose an offset between UTC−12 and UTC+14.']);
                        }
                        if (! array_filter(array_intersect_key($settings, array_flip(['show_days','show_hours','show_minutes','show_seconds'])))) {
                            throw ValidationException::withMessages(["$bp.settings.show_seconds" => 'Select at least one countdown unit.']);
                        }
                        if (filled($settings['button_label'] ?? null) !== filled($settings['button_url'] ?? null)) {
                            throw ValidationException::withMessages(["$bp.settings.button_url" => 'Provide both button label and URL, or neither.']);
                        }
                        if (filled($settings['target'] ?? null) && ((int) substr($settings['target'],0,4) < 1970 || (int) substr($settings['target'],0,4) > 9999)) {
                            throw ValidationException::withMessages(["$bp.settings.target" => 'Choose a date from 1970 through 9999.']);
                        }
                    }
                    if ($block['type'] === 'pricing_table') {
                        $plans = json_decode($block['settings']['items'], true);
                        Validator::make(['plans'=>$plans], [
                            'plans'=>['present','array','list','max:8'],
                            'plans.*'=>['required','array:name,price,period,description,features,highlighted,badge,button_label,button_url'],
                            'plans.*.name'=>['required','string','max:150'],
                            'plans.*.price'=>['required','string','max:100'],
                            'plans.*.period'=>['present','nullable','string','max:100'],
                            'plans.*.description'=>['present','nullable','string','max:1000'],
                            'plans.*.features'=>['present','array','list','max:30'],
                            'plans.*.features.*'=>['required','array:label,included'],
                            'plans.*.features.*.label'=>['required','string','max:300'],
                            'plans.*.features.*.included'=>['required','boolean'],
                            'plans.*.highlighted'=>['required','boolean'],
                            'plans.*.badge'=>['present','nullable','string','max:100'],
                            'plans.*.button_label'=>['present','nullable','string','max:120'],
                            'plans.*.button_url'=>$definitions['image']['fields']['src'],
                        ])->validate();
                        foreach ($plans as $plan) {
                            if (filled($plan['button_label']) !== filled($plan['button_url'])) {
                                throw ValidationException::withMessages(["$bp.settings.items"=>'Provide both button label and URL, or neither.']);
                            }
                        }
                    }
                    if ($block['type'] === 'testimonials') {
                        $items = json_decode($block['settings']['items'], true);
                        Validator::make(['items'=>$items], [
                            'items'=>['present','array','list','max:20'],
                            'items.*'=>['required','array:quote,name,role,src,rating'],
                            'items.*.quote'=>['required','string','max:3000'],
                            'items.*.name'=>['required','string','max:150'],
                            'items.*.role'=>['present','nullable','string','max:200'],
                            'items.*.src'=>$definitions['image']['fields']['src'],
                            'items.*.rating'=>['present','nullable','integer','between:1,5'],
                        ])->validate();
                    }
                    if (in_array($block['type'], ['gallery','carousel'], true)) {
                        $images = json_decode($block['settings']['items'], true);
                        Validator::make(['images'=>$images], [
                            'images'=>['present','array','list','max:40'],
                            'images.*'=>['required','array:src,alt,caption'],
                            'images.*.src'=>['present','nullable','string','max:2048', 'regex:~\\A(?:https://[^\\s\\\\]+|/(?!/)[^\\s\\\\]*)\\z~i'],
                            'images.*.alt'=>['present','nullable','string','max:500'],
                            'images.*.caption'=>['present','nullable','string','max:500'],
                        ])->validate();
                    }
                    if ($block['type'] === 'navigation_links') {
                        $lines = preg_split('/\R/u', trim((string) ($block['settings']['links'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);
                        if (count($lines) > 40) {
                            throw ValidationException::withMessages(["$bp.settings.links" => 'At most 40 custom links are allowed.']);
                        }
                        foreach ($lines as $line) {
                            $parts = array_map('trim', explode('|', $line, 2));
                            if (count($parts) !== 2 || $parts[0] === '' || mb_strlen($parts[0]) > 120 || ! preg_match('~\A(?:https://[^\s\\\\]+|/(?!/)[^\s\\\\]*)\z~i', $parts[1])) {
                                throw ValidationException::withMessages(["$bp.settings.links" => 'Enter one label | HTTPS or local URL per line.']);
                            }
                        }
                    }
                    if (in_array($block['type'], ['faq','accordion','tabs'], true)) {
                        $items = json_decode($block['settings']['items'], true);
                        Validator::make(['items'=>$items], [
                            'items'=>['required','array','list','min:1','max:20'],
                            'items.*'=>['required','array:label,html'],
                            'items.*.label'=>['required','string','max:300'],
                            'items.*.html'=>['present','nullable','string','max:5000'],
                        ])->validate();
                        $config = \HTMLPurifier_Config::createDefault();
                        $config->set('HTML.DefinitionID', 'cms-rich-text-v2');
                        $config->set('HTML.DefinitionRev', 1);
                        $config->set('Cache.DefinitionImpl', null);
                        $config->set('HTML.Allowed', 'p[style],br,strong,b,em,i,s,strike,u,mark,blockquote,ul,ol[start],li,h1[style],h2[style],h3[style],h4[style],h5[style],h6[style],code,pre,hr,a[href|title],img[src|alt|title]');
                        $config->set('CSS.AllowedProperties', ['text-align']);
                        $config->set('URI.AllowedSchemes', ['https'=>true,'mailto'=>true,'tel'=>true]);
                        // Relative CMS media and page URLs must use an allowed default scheme.
                        $config->set('URI.DefaultScheme', 'https');
                        if ($definition = $config->maybeGetRawHTMLDefinition()) {
                            $definition->addElement('mark', 'Inline', 'Inline', 'Common');
                        }
                        $purifier = new \HTMLPurifier($config);
                        foreach ($items as &$item) {
                            $item['html'] = $purifier->purify((string) ($item['html'] ?? ''));
                        }
                        unset($item);
                        $encoded = json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
                        if (mb_strlen($encoded) > 120000) {
                            throw ValidationException::withMessages(["$bp.settings.items" => 'Interactive content is too large.']);
                        }
                        $layout['sections'][$si]['columns'][$ci]['blocks'][$bi]['settings']['items'] = $encoded;
                    }
                    if ($block['type'] === 'rich_text' || (in_array($block['type'], ['hero','card','call_to_action'], true) && isset($block['settings']['description_html']))) {
                        // Allow the CMS editor formatting subset; executable HTML remains forbidden.
                        $config = \HTMLPurifier_Config::createDefault();
                        $config->set('HTML.DefinitionID', 'cms-rich-text-v2');
                        $config->set('HTML.DefinitionRev', 1);
                        $config->set('Cache.DefinitionImpl', null);
                        $config->set('HTML.Allowed', 'p[style],br,strong,b,em,i,s,strike,u,mark,blockquote,ul,ol[start],li,h1[style],h2[style],h3[style],h4[style],h5[style],h6[style],code,pre,hr,a[href|title],img[src|alt|title]');
                        $config->set('CSS.AllowedProperties', ['text-align']);
                        $config->set('URI.AllowedSchemes', ['https'=>true,'mailto'=>true,'tel'=>true]);
                        // Relative CMS media and page URLs must use an allowed default scheme.
                        $config->set('URI.DefaultScheme', 'https');
                        if ($definition = $config->maybeGetRawHTMLDefinition()) {
                            $definition->addElement('mark', 'Inline', 'Inline', 'Common');
                        }
                        $key = $block['type'] === 'rich_text' ? 'html' : 'description_html';
                        $layout['sections'][$si]['columns'][$ci]['blocks'][$bi]['settings'][$key] = (new \HTMLPurifier($config))->purify((string) ($block['settings'][$key] ?? ''));
                    }
                }
            }
        }
        return app(LinkedStyleService::class)->resolve($layout, true);
    }
}
