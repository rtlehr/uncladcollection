<?php

namespace App\Services\Cms;

use Illuminate\Support\Str;

/** Built-in, independent page designs. No database records are changed. */
class FooterStarterTemplates
{
    public function all(): array
    {
        $block = fn (string $type, array $settings, array $style = []) => ['id'=>(string) Str::uuid(), 'type'=>$type, 'settings'=>$settings, ...($style ? ['style'=>$style] : [])];
        $heading = fn (string $text) => $block('heading', ['text'=>$text,'level'=>3], ['fontSize'=>16]);
        $logo = fn ($align='left') => $block('brand_logo', ['variant'=>'auto','width'=>180,'align'=>$align,'link_home'=>1]);
        $social = fn ($align='left') => $block('social_media', ['size'=>22,'gap'=>12,'orientation'=>'horizontal','show_labels'=>0,'align'=>$align]);
        $links = fn ($source, $orientation='vertical', $align='left') => $block('navigation_links', ['source'=>$source,'links'=>'','orientation'=>$orientation,'align'=>$align,'gap'=>10]);
        $legal = fn ($align='left') => $block('legal_links', ['orientation'=>'horizontal','align'=>$align,'gap'=>12]);
        $copyright = fn ($align='left') => $block('copyright', ['text'=>'© {year} {site}. All rights reserved.','align'=>$align], ['fontSize'=>12]);
        $contact = fn () => $block('contact_information', ['email'=>'','show_email'=>1,'phone'=>'','address'=>'']);
        $hours = fn () => $block('business_hours', ['hours'=>'']);
        $section = function (array $columns, string $bg, string $fg, int $padding=32) {
            $n=count($columns);
            return ['id'=>(string) Str::uuid(), 'columns'=>array_map(fn ($blocks,$i)=>['id'=>(string) Str::uuid(),'width'=>intdiv(100,$n)+($i<100%$n?1:0),'blocks'=>$blocks],$columns,array_keys($columns)), 'style'=>['sectionWidth'=>'bleed','backgroundColor'=>$bg,'color'=>$fg,'paddingTop'=>$padding,'paddingBottom'=>$padding,'paddingLeft'=>24,'paddingRight'=>24,'gap'=>24,'fontSize'=>14], 'responsive'=>['tablet'=>['columns'=>'stack'],'mobile'=>['columns'=>'stack']]];
        };
        $bottom = fn ($bg,$fg) => $section([[$copyright('center'),$legal('center')]],$bg,$fg,16);
        $starter = fn ($id,$name,$description,$sections) => ['id'=>$id,'name'=>$name,'description'=>$description,'layout'=>['schema_version'=>1,'sections'=>$sections]];
        return [
            $starter('traditional','Traditional footer','Four columns for branding, company, resources and contact.',[
                $section([[$logo(),$social()],[$heading('Company'),$links('footer_company')],[$heading('Resources'),$links('footer_resources')],[$heading('Contact'),$contact()]],'#253749','#FFFFFF'),$bottom('#253749','#FFFFFF')]),
            $starter('minimal','Minimal footer','Centered branding, links and copyright.',[
                $section([[$logo('center'),$links('footer_company','horizontal','center'),$social('center'),$legal('center'),$copyright('center')]],'#F2EDE5','#453C31')]),
            $starter('business','Business footer','Branding, contact, hours and company links.',[
                $section([[$logo(),$contact(),$social()],[$heading('Business hours'),$hours()],[$heading('Company'),$links('footer_company')]],'#34483E','#FFFFFF'),$bottom('#34483E','#FFFFFF')]),
            $starter('marketplace','Marketplace footer','Feature-aware store and blog links, resources and contact.',[
                $section([[$logo(),$social()],[$heading('Explore'),$links('marketplace')],[$heading('Company'),$links('footer_company')],[$heading('Contact'),$contact()]],'#334155','#FFFFFF'),$bottom('#334155','#FFFFFF')]),
            $starter('modern','Modern footer','Introductory callout above three columns.',[
                $section([[$block('heading',['text'=>'Stay connected','level'=>2,'align'=>'center']),$block('button',['label'=>'Explore our website','url'=>'/','variant'=>'outline','align'=>'center']),$social('center')]],'#252525','#FFFFFF',24),$section([[$logo()],[$heading('Explore'),$links('marketplace')],[$heading('Contact'),$contact()]],'#252525','#FFFFFF'),$bottom('#252525','#FFFFFF')]),
        ];
    }
}
