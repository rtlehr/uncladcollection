<?php
namespace App\Services\Cms;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
class FormDefinitionValidator
{
    public const TYPES = ['text','textarea','email','tel','number','select','radio','checkboxes','date','time','url','consent','instructions','file'];
    public function validate(array $definition): array
    {
        $data = Validator::make(['definition'=>$definition], [
            'definition'=>'required|array:title,instructions,success,submit_label,fields,notifications,availability',
            'definition.availability'=>'sometimes|array:opens_on,closes_on,max_submissions,verified_only,min_seconds,retention_days',
            'definition.availability.opens_on'=>'nullable|date_format:Y-m-d',
            'definition.availability.closes_on'=>'nullable|date_format:Y-m-d',
            'definition.availability.max_submissions'=>'nullable|integer|between:1,1000000',
            'definition.availability.verified_only'=>'sometimes|boolean',
            'definition.availability.min_seconds'=>'nullable|integer|between:0,30',
            'definition.availability.retention_days'=>'nullable|integer|between:30,3650',
            'definition.title'=>'required|string|max:150',
            'definition.instructions'=>'nullable|string|max:20000',
            'definition.success'=>'nullable|string|max:20000',
            'definition.submit_label'=>'required|string|max:80',
            'definition.notifications'=>'sometimes|array:staff,subject,body,respondent_field,respondent_subject,respondent_body,auto_ticket,html_email,routes,guest_confirmation',
            'definition.notifications.guest_confirmation'=>'sometimes|boolean',
            'definition.notifications.html_email'=>'sometimes|boolean',
            'definition.notifications.routes'=>'nullable|array|max:10',
            'definition.notifications.routes.*'=>'required|array:field,value,email',
            'definition.notifications.routes.*.field'=>'required|uuid',
            'definition.notifications.routes.*.value'=>'required|string|max:150',
            'definition.notifications.routes.*.email'=>'required|email:rfc|max:254',
            'definition.notifications.staff'=>'nullable|array|max:10',
            'definition.notifications.staff.*'=>'required|email:rfc|max:254|distinct',
            'definition.notifications.subject'=>'nullable|string|max:150',
            'definition.notifications.body'=>'nullable|string|max:20000',
            'definition.notifications.respondent_field'=>'nullable|uuid',
            'definition.notifications.respondent_subject'=>'nullable|string|max:150',
            'definition.notifications.respondent_body'=>'nullable|string|max:20000',
            'definition.notifications.auto_ticket'=>'sometimes|boolean',
            'definition.fields'=>'present|array|max:50',
            'definition.fields.*'=>'required|array:id,type,label,placeholder,required,default,options,html,width,tablet_width,mobile_width,condition,min_length,max_length,min_value,max_value,file_types,file_max_mb,file_max_count,ai_actions,ai_instructions',
            'definition.fields.*.ai_actions'=>'sometimes|array|max:5',
            'definition.fields.*.ai_actions.*'=>'required|in:generate,rewrite,proofread,shorten,expand',
            'definition.fields.*.ai_instructions'=>'nullable|string|max:1000',
            'definition.fields.*.id'=>'required|uuid|distinct',
            'definition.fields.*.type'=>['required',Rule::in(self::TYPES)],
            'definition.fields.*.label'=>'required|string|max:150',
            'definition.fields.*.placeholder'=>'nullable|string|max:250',
            'definition.fields.*.required'=>'required|boolean',
            'definition.fields.*.default'=>'nullable|string|max:2000',
            'definition.fields.*.options'=>'present|array|max:50',
            'definition.fields.*.options.*'=>'required|string|max:150',
            'definition.fields.*.width'=>'nullable|integer|in:25,33,50,67,75,100',
            'definition.fields.*.tablet_width'=>'nullable|integer|in:25,33,50,67,75,100',
            'definition.fields.*.mobile_width'=>'nullable|integer|in:25,33,50,67,75,100',
            'definition.fields.*.condition'=>'nullable|array:field,value',
            'definition.fields.*.condition.field'=>'required_with:definition.fields.*.condition|uuid',
            'definition.fields.*.condition.value'=>'required_with:definition.fields.*.condition|string|max:150',
            'definition.fields.*.min_length'=>'nullable|integer|min:0|max:10000',
            'definition.fields.*.max_length'=>'nullable|integer|min:1|max:10000',
            'definition.fields.*.min_value'=>'nullable|numeric|between:-1000000000,1000000000',
            'definition.fields.*.max_value'=>'nullable|numeric|between:-1000000000,1000000000',
            'definition.fields.*.file_types'=>'nullable|array|min:1|max:3',
            'definition.fields.*.file_types.*'=>'required|in:jpg,png,pdf',
            'definition.fields.*.file_max_mb'=>'nullable|integer|min:1|max:5',
            'definition.fields.*.file_max_count'=>'nullable|integer|min:1|max:3',
            'definition.fields.*.html'=>'nullable|string|max:20000',
        ])->validate()['definition'];
        if (isset($data['availability'])) {
            $a = &$data['availability'];
            if (!empty($a['opens_on']) && !empty($a['closes_on']) && $a['opens_on'] > $a['closes_on']) {
                throw ValidationException::withMessages(['definition.availability.closes_on'=>'Closing date must not precede opening date.']);
            }
            foreach (['max_submissions','min_seconds','retention_days'] as $key) if (isset($a[$key])) $a[$key]=(int)$a[$key];
            if (isset($a['verified_only'])) $a['verified_only']=(bool)$a['verified_only'];
            unset($a);
        }
        $config = \HTMLPurifier_Config::createDefault();
        $config->set('Cache.DefinitionImpl', null);
        $config->set('HTML.Allowed','p,br,strong,b,em,i,u,s,blockquote,ul,ol,li,h1,h2,h3,h4,code,pre,a[href|title],img[src|alt|title]');
        $config->set('URI.AllowedSchemes',['https'=>true,'mailto'=>true,'tel'=>true]);
        $config->set('URI.DefaultScheme','https');
        $purifier = new \HTMLPurifier($config);
        foreach (['instructions','success'] as $key) $data[$key]=$purifier->purify($data[$key]??'');
        foreach ($data['fields'] as $i=>&$field) {
            if (!in_array($field['type'], ['text','textarea'], true)) unset($field['ai_actions'], $field['ai_instructions']);
            elseif (isset($field['ai_actions'])) $field['ai_actions'] = array_values(array_unique($field['ai_actions']));
            $field['required']=(bool)$field['required'];
            $field['placeholder']=$field['placeholder']??'';
            $field['default']=$field['default']??'';
            $field['options']=array_values(array_map('trim',$field['options']));
            if (in_array($field['type'],['select','radio','checkboxes'],true)) {
                if (!$field['options'] || in_array('', $field['options'],true) || count(array_unique($field['options']))!==count($field['options'])) throw ValidationException::withMessages(["definition.fields.$i.options"=>'Provide unique, nonempty choices.']);
                if (($field['default']??'')!=='' && !in_array($field['default'],$field['options'],true)) throw ValidationException::withMessages(["definition.fields.$i.default"=>'Default must match a choice.']);
            } else $field['options']=[];
            if (in_array($field['type'],['consent','instructions'],true)) $field['default']='';
            if ($field['type']==='instructions') $field['required']=false;
            if ($field['type']==='file') {
                $field['default']='';
                $field['file_types']=array_values(array_unique($field['file_types']??['jpg','png','pdf']));
                $field['file_max_mb']=(int)($field['file_max_mb']??5);
                $field['file_max_count']=(int)($field['file_max_count']??1);
            } else unset($field['file_types'],$field['file_max_mb'],$field['file_max_count']);
            $field['html']=$field['type']==='instructions'?$purifier->purify($field['html']??''):'';
        }
        unset($field);
        $earlier=[];
        foreach ($data['fields'] as $i=>&$field) {
            $condition=$field['condition']??null;
            if ($condition !== null) {
                $source=$earlier[$condition['field']]??null;
                if (!$source || !in_array($source['type'],['select','radio'],true) || !in_array($condition['value'],$source['options'],true)) throw ValidationException::withMessages(["definition.fields.$i.condition"=>'Choose a valid option from an earlier dropdown or radio field.']);
            }
            foreach (['min_length','max_length'] as $key) {
                if (!in_array($field['type'],['text','textarea','tel'],true)) unset($field[$key]);
                elseif (isset($field[$key]) && $field[$key]>($field['type']==='textarea'?10000:2000)) throw ValidationException::withMessages(["definition.fields.$i.$key"=>'Length exceeds the field limit.']);
            }
            if ($field['type']!=='number') unset($field['min_value'],$field['max_value']);
            foreach ([['min_length','max_length'],['min_value','max_value']] as [$min,$max]) {
                if (isset($field[$min],$field[$max]) && $field[$min]>$field[$max]) throw ValidationException::withMessages(["definition.fields.$i.$max"=>'Maximum must be at least the minimum.']);
            }
            $earlier[$field['id']]=$field;
        }
        unset($field);
        if (isset($data['notifications'])) {
            $n=&$data['notifications'];
            foreach ($n['routes']??[] as $i=>$route) {
                $source=$earlier[$route['field']]??null;
                if (!$source || !in_array($source['type'],['select','radio'],true) || !in_array($route['value'],$source['options'],true)) throw ValidationException::withMessages(["definition.notifications.routes.$i.value"=>'Choose a valid dropdown or radio option.']);
            }
            if (!empty($n['guest_confirmation']) && (empty($n['respondent_field']) || (int)($data['availability']['min_seconds']??0)<5)) throw ValidationException::withMessages(['definition.notifications.guest_confirmation'=>'Choose an email field and require at least five seconds of completion time.']);
            if (isset($n['html_email'])) $n['html_email']=(bool)$n['html_email'];
            foreach (['body','respondent_body'] as $key) $n[$key]=$purifier->purify($n[$key]??'');
            foreach (['subject','respondent_subject'] as $key) $n[$key]=trim(preg_replace('/[\r\n]+/',' ',$n[$key]??''));
            if (!empty($n['respondent_field']) && !collect($data['fields'])->contains(fn($f)=>$f['id']===$n['respondent_field'] && $f['type']==='email')) throw ValidationException::withMessages(['definition.notifications.respondent_field'=>'Choose an email field.']);
        }
        return $data;
    }
}
