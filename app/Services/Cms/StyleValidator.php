<?php

namespace App\Services\Cms;

use Illuminate\Support\Facades\Validator;

class StyleValidator
{
    public function validate(array $node, string $path): void
    {
        $fields = [
            'backgroundColor' => ['string', 'regex:/\A#[0-9a-fA-F]{6}\z/'],
            'color' => ['string', 'regex:/\A#[0-9a-fA-F]{6}\z/'],
            'backgroundImage' => ['string', 'max:2048', 'regex:~\A(?:https://[^\s\\\\"\x27()]+|/(?!/)[^\s\\\\"\x27()]*)\z~i'],
            'backgroundMode' => ['in:auto,none,image,gradient'],
            'gradientStart' => ['string', 'regex:/\A#[0-9a-fA-F]{6}\z/'],
            'gradientEnd' => ['string', 'regex:/\A#[0-9a-fA-F]{6}\z/'],
            'gradientAngle' => ['integer', 'between:0,360'],
            'overlayColor' => ['string', 'regex:/\A#[0-9a-fA-F]{6}\z/'],
            'overlayOpacity' => ['integer', 'between:0,100'],
            'backgroundSize' => ['in:cover,contain,auto'],
            'backgroundPosition' => ['in:center,top,bottom,left,right'],
            'textAlign' => ['in:left,center,right'],
            'fontWeight' => ['integer', 'in:400,500,600,700'],
            'fontSize' => ['integer', 'between:10,96'],
            'sectionWidth' => ['in:contained,bleed,full'],
            'contentMaxWidth' => ['integer', 'between:100,2400'],
            'emptyMode' => ['in:show,hide_dynamic'],
            'maxWidth' => ['integer', 'between:100,2400'],
            'minHeight' => ['integer', 'between:0,1200'],
            'borderWidth' => ['integer', 'between:0,20'],
            'borderColor' => ['string', 'regex:/\A#[0-9a-fA-F]{6}\z/'],
            'borderRadius' => ['integer', 'between:0,100'],
            'shadow' => ['in:none,small,medium,large'],
            'opacity' => ['integer', 'between:10,100'],
            'borderStyle' => ['in:solid,dashed,dotted,double'],
            'verticalAlign' => ['in:start,center,end,stretch'],
            'horizontalAlign' => ['in:start,center,end,stretch'],
            'gap' => ['integer', 'between:0,100'],
        ];
        foreach (['padding', 'margin'] as $kind) {
            foreach (['Top', 'Right', 'Bottom', 'Left'] as $side) {
                $fields[$kind.$side] = ['integer', 'between:0,160'];
            }
        }
        if (! array_key_exists('style', $node)) {
            return;
        }
        $rules = ['style' => ['present', 'array:'.implode(',', array_keys($fields))]];
        foreach ($fields as $key => $constraints) {
            $rules["style.$key"] = ['sometimes', 'required', ...$constraints];
        }
        $validator = Validator::make(['style' => $node['style']], $rules);
        if ($validator->fails()) {
            $errors = [];
            foreach ($validator->errors()->messages() as $key => $messages) $errors["$path.$key"] = $messages;
            throw \Illuminate\Validation\ValidationException::withMessages($errors);
        }
    }
    /** Validate optional device overrides independently of the base style. */
    public function validateResponsive(array $node, string $path, ?int $columnCount = null): void
    {
        if (! array_key_exists('responsive', $node)) {
            return;
        }
        $rules = ['responsive' => ['present', 'array:desktop,tablet,mobile']];
        foreach (['desktop', 'tablet', 'mobile'] as $device) {
            $key = "responsive.$device";
            $allowed = $device === 'desktop' ? 'hidden' : 'hidden,style'.($columnCount !== null ? ',columns,widths' : '');
            $rules[$key] = ['sometimes', 'array:'.$allowed];
            $rules["$key.hidden"] = ['sometimes', 'boolean'];
            if ($device !== 'desktop' && $columnCount !== null) {
                $rules["$key.columns"] = ['sometimes', 'in:row,stack'];
                $rules["$key.widths"] = ['sometimes', 'array', 'list', 'size:'.$columnCount];
                $rules["$key.widths.*"] = ['integer', 'between:1,100'];
            }
        }
        $validator = Validator::make(['responsive' => $node['responsive']], $rules);
        if ($validator->fails()) {
            $errors = [];
            foreach ($validator->errors()->messages() as $key => $messages) $errors["$path.$key"] = $messages;
            throw \Illuminate\Validation\ValidationException::withMessages($errors);
        }
        foreach ($node['responsive'] as $device => $override) {
            $this->validate($override, "$path.responsive.$device");
            if (isset($override['widths']) && array_sum($override['widths']) != 100) {
                throw \Illuminate\Validation\ValidationException::withMessages(["$path.responsive.$device.widths" => 'Column widths must total 100 percent.']);
            }
            if (array_key_exists('hidden', $override) && ! is_bool($override['hidden'])) {
                throw \Illuminate\Validation\ValidationException::withMessages(["$path.responsive.$device.hidden" => 'Visibility must be a boolean.']);
            }
        }
    }
}
