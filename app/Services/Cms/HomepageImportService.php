<?php

namespace App\Services\Cms;

use App\Models\Image;
use App\Models\PublicPage;
use App\Models\User;
use App\Services\MarketplaceFeatureService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class HomepageImportService
{
    public function __construct(private PageVersionService $versions, private MarketplaceFeatureService $features) {}

    public function create(User $actor): PublicPage
    {
        Gate::forUser($actor)->authorize('create', PublicPage::class);
        return DB::transaction(function () use ($actor) {
            $page = PublicPage::create([
                'title' => 'Homepage redesign', 'slug' => 'homepage-redesign-'.Str::lower(Str::random(12)),
                'page_type' => PublicPage::TYPE_STANDARD, 'status' => PublicPage::STATUS_DRAFT,
                'is_active' => false, 'navigation_locations' => [],
                'created_by_user_id' => $actor->id, 'updated_by_user_id' => $actor->id,
            ]);
            $this->versions->saveDraft($page, $actor, $this->layout(public_site_settings()), null);
            return $page;
        });
    }

    public function layout(array $settings): array
    {
        $h = $settings['homepage'] ?? [];
        $text = static fn ($key, $fallback, $max = 500) => mb_substr(is_string($h[$key] ?? null) && trim($h[$key]) !== '' ? $h[$key] : $fallback, 0, $max);
        $show = static fn ($key) => filter_var($h[$key] ?? true, FILTER_VALIDATE_BOOLEAN);
        $block = static fn ($type, $settings) => ['id'=>(string) Str::uuid(), 'type'=>$type, 'settings'=>$settings];
        $column = static fn ($blocks, $width=100) => ['id'=>(string) Str::uuid(), 'width'=>$width, 'blocks'=>$blocks];
        $section = static fn ($columns, $style=[]) => ['id'=>(string) Str::uuid(), 'columns'=>$columns, 'style'=>array_merge(['sectionWidth'=>'contained','contentMaxWidth'=>1200,'paddingTop'=>32,'paddingBottom'=>32,'paddingLeft'=>20,'paddingRight'=>20,'gap'=>16],$style)];
        $heading = static fn ($value, $level=2) => $block('heading', ['text'=>$value,'level'=>$level,'align'=>'center']);
        $paragraph = static fn ($value) => $block('text', ['text'=>$value,'align'=>'center']);
        $safeUrl = static function ($value): ?string {
            if (!is_string($value) || strlen($value)>2048 || preg_match('/[\s\\\\]/', $value)) return null;
            if (str_starts_with($value, '/') && !str_starts_with($value, '//')) return $value;
            if (str_starts_with(strtolower($value), 'https://')) return $value;
            // Local development storage may return absolute HTTP URLs. Keep only same-origin paths.
            $base = parse_url((string) config('app.url'));
            $url = parse_url($value);
            if (is_array($base) && is_array($url) && isset($url['host'], $base['host']) && strtolower($url['host']) === strtolower($base['host']) && ($url['port'] ?? null) === ($base['port'] ?? null) && !isset($url['user'], $url['pass'])) {
                $path = $url['path'] ?? '/';
                return str_starts_with($path, '/') && !str_starts_with($path, '//') ? $path. (isset($url['query']) ? '?'.$url['query'] : '') : null;
            }
            return null;
        };
        $sections = [];
        if ($show('show_hero')) {
            $image = null;
            if ($this->features->enabled('store') && (int) ($h['hero_image_id'] ?? 0)>0) {
                $record = Image::query()->where('is_active',true)->find((int) $h['hero_image_id']);
                $image = $safeUrl($record?->thumbnail_url ?? $record?->icon_url);
            }
            $hero = [
                'eyebrow'=>$text('hero_eyebrow','Welcome'), 'title'=>$text('hero_title','Welcome to our website.'), 'description'=>$text('hero_description','Explore our website.',2000),
                'src'=>$image, 'height'=>520, 'align'=>'left', 'show_search'=>1,
            ];
            foreach ([['store','primary','Browse Marketplace','/images'],['blog','secondary','Read Stories','/blog']] as [$feature,$key,$label,$url]) {
                if ($this->features->enabled($feature) && ($href=$safeUrl($text('hero_'.$key.'_button_url',$url,2048)))) {
                    $hero[$key.'_label']=$text('hero_'.$key.'_button_label',$label,120);
                    $hero[$key.'_url']=$href;
                    $hero[$key.'_feature']=$feature;
                }
            }
            $sections[]=$section([$column([$block('hero',$hero)])],['sectionWidth'=>'bleed','paddingTop'=>0,'paddingBottom'=>0,'paddingLeft'=>0,'paddingRight'=>0,'backgroundColor'=>'#171717']);
        }
        if ($show('show_advertisement') && $this->features->enabled('advertising')) {
            $sections[]=$section([$column([$block('advertisement',['placement'=>'homepage-below-hero'])])]);
        }
        $defaults=['statistics','about','collections','discovery','articles','cta'];
        $order=$h['section_order']??[];
        if (is_string($order)) $order=json_decode($order,true);
        $order=is_array($order)?array_values(array_unique(array_filter($order,fn($key)=>is_string($key)&&in_array($key,$defaults,true)))):[];
        $order=array_merge($order,array_diff($defaults,$order));
        foreach ($order as $key) {
            if ($key==='statistics' && $show('show_statistics') && $this->features->enabled('store') && $this->features->enabled('blog')) {
                $sections[]=$section([$column([$block('statistics',[])])]);
            } elseif ($key==='about' && $show('show_about')) {
                $sections[]=$section([$column([$heading($text('about_eyebrow','About us'),3),$heading($text('why_title','About our website')),$paragraph($text('why_description','Discover what we have to offer.',20000))])]);
                $cards=[];
                foreach ([['Respectful by design','Carefully selected content for our audience.'],['Purpose-built licensing','Clear options for digital publishing, organizations, clubs, resorts, and campaigns.'],['Community perspective','Creative media and stories shaped around our community.'],['More than stock media','Stories, guidance, advocacy, ideas, and resources alongside the marketplace.']] as $i=>[$title,$description]) {
                    $n=$i+1;
                    $cards[]=$column([$block('card',['title'=>$text("about_card_{$n}_title",$title),'description'=>$text("about_card_{$n}_description",$description,2000),'src'=>null,'align'=>'left'])],25);
                }
                $sections[]=$section($cards);
            } elseif ($key==='collections' && $show('show_featured_collections') && $this->features->enabled('collections')) {
                $sections[]=$section([$column([$heading($text('collections_eyebrow','Curated collections'),3),$heading($text('collections_title','Explore our collections')),$paragraph($text('collections_description','Browse our collections.',20000)),$block('featured_collections',['limit'=>6])])],['emptyMode'=>'hide_dynamic']);
            } elseif ($key==='articles' && $show('show_latest_articles') && $this->features->enabled('blog')) {
                $sections[]=$section([$column([$heading($text('articles_eyebrow','Ideas and experiences'),3),$heading($text('articles_title','Latest articles')),$paragraph($text('articles_description','Read our latest articles.',20000)),$block('latest_articles',['limit'=>6])])],['emptyMode'=>'hide_dynamic']);
            } elseif ($key==='discovery' && $show('show_discovery') && $show('show_featured_images') && $this->features->enabled('store')) {
                $sections[]=$section([$column([$heading($text('images_title','Explore our image library')),$paragraph($text('images_description','Discover our imagery.',20000)),$block('featured_products',['limit'=>12])])],['emptyMode'=>'hide_dynamic']);
            } elseif ($key==='cta' && $show('show_cta') && $this->features->enabled('store') && $this->features->enabled('customer_registration')) {
                $sections[]=$section([$column([$block('call_to_action',['title'=>$text('cta_title','Explore the marketplace'),'description'=>$text('cta_description','Create an account to get started.',2000),'label'=>$text('cta_button_label','Create an Account',120),'url'=>'/register','align'=>'center'])])]);
            }
        }
        return ['schema_version'=>1,'sections'=>$sections];
    }
}
