<?php
namespace App\Services\Cms;

use App\Models\PublicPage;
use App\Models\User;
use App\Services\MarketplaceFeatureService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class NavigationService
{
    public const DESTINATIONS = ['home'=>'/', 'store'=>'/images', 'blog'=>'/blog', 'support'=>'/support', 'cart'=>'/cart', 'wish_lists'=>'/account/wish-lists'];
    public const ICONS = ['home','store','image','book','mail','info','calendar','heart','user','help','external','download','star','menu'];

    public function validateAppearance(array $appearance): array
    {
        $rules = ['appearance'=>['array:desktop,mobile']];
        foreach (['desktop','mobile'] as $device) {
            $prefix = 'appearance.'.$device;
            $rules[$prefix] = ['sometimes','array:text_color,background_color,hover_color,hover_background,dropdown_color,dropdown_background,font_size,font_weight,font_family,gap,padding_x,padding_y,radius,alignment'];
            foreach (['text_color','background_color','hover_color','hover_background','dropdown_color','dropdown_background'] as $key) {
                $rules[$prefix.'.'.$key] = ['nullable','regex:/^#[0-9a-fA-F]{6}$/'];
            }
            foreach (['font_size'=>[10,24],'gap'=>[0,40],'padding_x'=>[0,24],'padding_y'=>[4,24],'radius'=>[0,24]] as $key=>$bounds) {
                $rules[$prefix.'.'.$key] = ['nullable','integer','between:'.$bounds[0].','.$bounds[1]];
            }
            $rules[$prefix.'.font_weight'] = ['nullable','in:400,500,600,700'];
            $rules[$prefix.'.font_family'] = ['nullable','in:inherit,sans,serif,mono'];
            $rules[$prefix.'.alignment'] = ['nullable','in:start,center,end'];
        }
        return Validator::make(['appearance'=>$appearance],$rules)->validate()['appearance'] ?? [];
    }

    public function publicAppearance(): array
    {
        if (!Schema::hasTable('cms_navigation')) return [];
        $row = DB::table('cms_navigation')->find(1);
        return $row && $row->active ? (json_decode($row->published_appearance ?? '[]',true) ?? []) : [];
    }

    public function validate(array $items): array
    {
        $items = Validator::make(['items'=>$items], [
            'items'=>['array','list','max:100'],
            'items.*'=>['array:id,parent,label,kind,target,feature,audience,permission,device,new_tab,icon'],
            'items.*.id'=>['required','uuid','distinct'], 'items.*.parent'=>['nullable','uuid'],
            'items.*.label'=>['required','string','max:80'], 'items.*.kind'=>['required','in:group,page,builtin,url'],
            'items.*.target'=>['nullable','string','max:1000'], 'items.*.feature'=>['nullable','in:'.implode(',',array_keys(config('marketplace-features')))],
            'items.*.audience'=>['required','in:all,guest,authenticated'], 'items.*.permission'=>['nullable','string','max:100'],
            'items.*.icon'=>['nullable','in:'.implode(',',self::ICONS)], 'items.*.device'=>['required','in:all,desktop,mobile'], 'items.*.new_tab'=>['required','boolean'],
        ])->validate()['items'] ?? [];
        $byId=collect($items)->keyBy('id');
        foreach ($items as $item) {
            $target=$item['target']??''; $parent=$item['parent']??null;
            $valid=match($item['kind']) {
                'group'=>true,
                'page'=>ctype_digit($target) && PublicPage::query()->whereKey((int)$target)->exists(),
                'builtin'=>isset(self::DESTINATIONS[$target]),
                'url'=>$this->safeUrl($target),
            };
            if (!$valid) throw ValidationException::withMessages(['items'=>'Invalid destination for '.$item['label'].'.']);
            if ($parent && (!$byId->has($parent) || $byId[$parent]['kind']!=='group' || !empty($byId[$parent]['parent']) || $item['kind']==='group')) {
                throw ValidationException::withMessages(['items'=>'Only one level of links under a top-level dropdown is supported.']);
            }
        }
        return $items;
    }
    private function safeUrl(string $url): bool
    {
        if (preg_match('/[\x00-\x20\x7f\\\\]/', $url)) return false;
        if (str_starts_with($url,'/') && !str_starts_with($url,'//')) return true;
        return filter_var($url,FILTER_VALIDATE_URL)!==false && in_array(strtolower((string)parse_url($url,PHP_URL_SCHEME)),['http','https'],true) && !parse_url($url,PHP_URL_USER) && !parse_url($url,PHP_URL_PASS);
    }
    public function publicMenu(?User $user): ?array
    {
        if (!Schema::hasTable('cms_navigation')) return null;
        $row=DB::table('cms_navigation')->find(1);
        if (!$row || !$row->active || $row->published===null) return null;
        return $this->resolve(json_decode($row->published,true)??[], $user);
    }
    public function resolve(array $items, ?User $user): array
    {
        $features=app(MarketplaceFeatureService::class);
        $pages=PublicPage::query()->published()->whereIn('id',collect($items)->where('kind','page')->pluck('target'))->get()->keyBy('id');
        $permissions=$user?->allPermissionNames()??[];
        $visible=function(array $i) use($user,$features,$permissions,$pages) {
            if (($i['audience']==='guest' && $user) || ($i['audience']==='authenticated' && !$user)) return null;
            if (!empty($i['permission']) && !in_array($i['permission'],$permissions,true)) return null;
            if (!empty($i['feature']) && !$features->enabled($i['feature'])) return null;
            $href=null; $target=$i['target']??'';
            if ($i['kind']==='page') {
                $page=$pages->get((int)$target); if (!$page) return null;
                $href=$page->publicUrl();
            } elseif ($i['kind']==='builtin') {
                $href=self::DESTINATIONS[$target]??null;
                if ($target==='wish_lists' && !$user) return null;
            } elseif ($i['kind']==='url' && $this->safeUrl($target)) $href=$target;
            if ($i['kind']!=='group' && !$href) return null;
            if ($href && str_starts_with($href,'/') && !$features->allowsPath(parse_url($href,PHP_URL_PATH)?:'/')) return null;
            return ['id'=>$i['id'],'label'=>$i['label'],'href'=>$href,'device'=>$i['device'],'new_tab'=>(bool)$i['new_tab'],'icon'=>$i['icon']??null];
        };
        $result=[];
        foreach ($items as $i) {
            if (!empty($i['parent']) || !($node=$visible($i))) continue;
            $node['children']=[];
            if ($i['kind']==='group') {
                foreach ($items as $child) if (($child['parent']??null)===$i['id'] && ($c=$visible($child))) $node['children'][]=$c;
                if (!$node['children']) continue;
            }
            $result[]=$node;
        }
        return $result;
    }
}
