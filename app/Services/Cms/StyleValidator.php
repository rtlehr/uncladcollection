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
            'backgroundSize' => ['in:cover,contain,auto'],
            'backgroundPosition' => ['in:center,top,bottom,left,right'],
            'textAlign' => ['in:left,center,right'],
            'fontWeight' => ['integer', 'in:400,500,600,700'],
            'fontSize' => ['integer', 'between:10,96'],
            'maxWidth' => ['integer', 'between:100,2400'],
            'minHeight' => ['integer', 'between:0,1200'],
            'borderWidth' => ['integer', 'between:0,20'],
            'borderColor' => ['string', 'regex:/\A#[0-9a-fA-F]{6}\z/'],
            'borderRadius' => ['integer', 'between:0,100'],
            'shadow' => ['in:none,small,medium,large'],
            'opacity' => ['integer', 'between:10,100'],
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
}
