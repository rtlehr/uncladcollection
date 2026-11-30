<?php

namespace App\Services\Cms;

use Illuminate\Support\Str;

/** Independent starter layouts; no installation-specific records or remote assets. */
class SectionStarterTemplates
{
    public function all(): array
    {
        $block = fn (string $type, array $settings, array $style = []) => ['id'=>(string) Str::uuid(), 'type'=>$type, 'settings'=>$settings, ...($style ? ['style'=>$style] : [])];
        $heading = fn ($text, $level=2, $align='left') => $block('heading', ['text'=>$text,'level'=>$level,'align'=>$align], ['fontSize'=>$level===1?42:28,'fontWeight'=>600]);
        $text = fn ($value,$align='left') => $block('text',['text'=>$value,'align'=>$align]);
        $image = fn () => $block('image',['src'=>null,'alt'=>'','caption'=>'','width'=>100,'align'=>'center']);
        $card = fn ($title,$description) => $block('card',['title'=>$title,'description'=>$description,'src'=>null,'align'=>'left'],['paddingTop'=>20,'paddingBottom'=>20,'paddingLeft'=>20,'paddingRight'=>20,'borderRadius'=>12,'shadow'=>'small']);
        $section = function (array $columns, int $padding=48, ?array $widths=null) {
            $n=count($columns);
            $widths ??= array_map(fn ($i)=>intdiv(100,$n)+($i<100%$n?1:0),array_keys($columns));
            return ['id'=>(string) Str::uuid(),'columns'=>array_map(fn ($blocks,$i)=>['id'=>(string) Str::uuid(),'width'=>$widths[$i],'blocks'=>$blocks],$columns,array_keys($columns)), 'style'=>['sectionWidth'=>'contained','contentMaxWidth'=>1200,'paddingTop'=>$padding,'paddingBottom'=>$padding,'paddingLeft'=>24,'paddingRight'=>24,'gap'=>24,'verticalAlign'=>'center'], 'responsive'=>['tablet'=>['columns'=>'stack'],'mobile'=>['columns'=>'stack','style'=>['paddingTop'=>28,'paddingBottom'=>28,'paddingLeft'=>16,'paddingRight'=>16]]]];
        };
        $intro = fn ($title,$description) => $section([[$heading($title,1,'center'),$text($description,'center')]],64);
        $split = fn ($title,$description) => $section([[$heading($title),$text($description)],[$image()]],48,[60,40]);
        $features = fn ($a,$b,$c) => $section([[$card(...$a)],[$card(...$b)],[$card(...$c)]]);
        $starter = fn ($id,$name,$category,$description,$sections) => ['id'=>'section-'.$id,'name'=>$name,'category'=>$category,'description'=>$description,'layout'=>['schema_version'=>1,'sections'=>[$sections]]];
        $contact = fn () => $block('contact_information',['email'=>null,'show_email'=>1,'phone'=>'','address'=>'']);
        $form = fn () => $block('form',['form_id'=>null]);
        $cta = fn ($title,$description) => $section([[$heading($title,2,'center'),$text($description,'center'),$contact()]],32);
        $dynamic = fn ($type,$limit=6) => $block($type,['limit'=>$limit]);
        $event = fn () => $block('events',['items'=>'[]','filter'=>'upcoming','sort'=>'date','desktop_columns'=>3,'tablet_columns'=>2,'mobile_columns'=>1,'gap'=>20]);
        $resources = fn () => $block('resources',['items'=>'[]','layout'=>'cards','button_label'=>'Download','desktop_columns'=>3,'tablet_columns'=>2,'mobile_columns'=>1]);
        $faq = fn () => $block('faq',['items'=>json_encode([['label'=>'How can I get more information?','html'=>'<p>Add your contact or enquiry instructions here.</p>'],['label'=>'Where can I find updates?','html'=>'<p>Add details about your latest news and updates here.</p>']],JSON_THROW_ON_ERROR),'initial'=>'none','multiple'=>0,'icon'=>'chevron','label_size'=>18,'body_size'=>16,'gap'=>12]);
        $grid = ['items'=>'[]','desktop_columns'=>3,'tablet_columns'=>2,'mobile_columns'=>1,'gap'=>20];
        $gallery = fn ($type,$mode) => $block($type,[...$grid,'mode'=>$mode,'ratio'=>'landscape','lightbox'=>1,'captions'=>1,'thumbnails'=>1]);
        $reviews = fn ($variant) => $block('testimonials',[...$grid,'align'=>'left','variant'=>$variant,'show_rating'=>1,'show_avatar'=>1]);
        $pricing = fn ($columns) => $block('pricing_table',[...$grid,'desktop_columns'=>$columns,'align'=>'center']);
        $wrap = fn ($title,$content) => $section([[$heading($title,2,'center'),$content]]);
        return [
            $starter('hero-centered','Centered hero','Hero','Centered headline and introductory text.',$intro('Welcome','Introduce your website and its purpose.')),
            $starter('hero-split','Split hero','Hero','Large headline with space for a feature image.',$section([[$heading('Discover something new',1),$text('Introduce your offering.')],[$image()]],64,[60,40])),
            $starter('hero-wide','Wide hero','Hero','Wide image beneath a centered introduction.',$section([[$heading('Welcome',1,'center'),$text('Add an introductory message.','center'),$image()]],64)),
            $starter('hero-minimal','Minimal hero','Hero','Compact headline and simple introduction.',$section([[$heading('Welcome',1),$text('Introduce your website.')]],24)),
            $starter('features-three','Three feature cards','Features','Three editable feature cards.',$features(['Feature one','Describe a feature.'],['Feature two','Describe a feature.'],['Feature three','Describe a feature.'])),
            $starter('features-four','Four feature cards','Features','Four equally sized feature cards.',$section(array_map(fn($i)=>[$card('Feature '.$i,'Describe a feature.')],range(1,4)))),
            $starter('features-two','Two feature cards','Features','Two spacious feature cards.',$section([[$card('Feature one','Describe a feature.')],[$card('Feature two','Describe a feature.')]])),
            $starter('image-left','Image left, text right','Content','Image and descriptive content.',$section([[$image()],[$heading('Our story'),$text('Add your content.')]],48,[40,60])),
            $starter('image-right','Text left, image right','Content','Text and a supporting image.',$split('Our story','Add your content.')),
            $starter('text-columns','Two-column text','Content','Two related text columns.',$section([[$heading('First topic'),$text('Add your content.')],[$heading('Second topic'),$text('Add your content.')]])),
            $starter('products','Featured products','Products','Dynamic marketplace product listing.',$wrap('Featured products',$dynamic('featured_products'))),
            $starter('collections','Featured collections','Products','Dynamic marketplace collections.',$wrap('Explore collections',$dynamic('featured_collections'))),
            $starter('reviews-cards','Review cards','Testimonials','Add genuine customer reviews in cards.',$wrap('Customer reviews',$reviews('card'))),
            $starter('reviews-plain','Customer quotations','Testimonials','Add genuine quotations without card backgrounds.',$wrap('What customers say',$reviews('plain'))),
            $starter('pricing-two','Two pricing plans','Pricing','Configure two pricing plans.',$wrap('Choose your plan',$pricing(2))),
            $starter('pricing-three','Three pricing plans','Pricing','Configure three pricing plans.',$wrap('Choose your plan',$pricing(3))),
            $starter('gallery-grid','Image grid','Galleries','Select images for a regular grid.',$wrap('Gallery',$gallery('gallery','grid'))),
            $starter('gallery-masonry','Masonry gallery','Galleries','Select images with varying proportions.',$wrap('Gallery',$gallery('gallery','masonry'))),
            $starter('gallery-carousel','Image carousel','Galleries','Select images for a carousel.',$wrap('Gallery',$gallery('carousel','grid'))),
            $starter('contact-details','Contact information','Contact','Contact details and business hours.',$section([[$heading('Contact us'),$contact()],[$heading('Business hours'),$block('business_hours',['hours'=>''])]])),
            $starter('contact-form','Contact form','Contact','Contact details beside a published form selector.',$section([[$heading('Get in touch'),$contact()],[$heading('Send a message'),$form()]])),
            $starter('map','Map and directions','Contact','Configure business locations.',$wrap('Visit us',$block('locations',['items'=>'[]','layout'=>'details','provider'=>'osm','height'=>400,'zoom'=>13,'click_to_load'=>1]))),
            $starter('team','Team profiles','Company','Editable profile cards without invented people.',$features(['Team member','Add name, role and biography.'],['Team member','Add name, role and biography.'],['Team member','Add name, role and biography.'])),
            $starter('mission','Mission and values','Company','Introduce your mission and values.',$section([[$heading('Our mission'),$text('Describe your mission.')],[$heading('Our values'),$text('Describe your values.')]])),
            $starter('promotion','Promotional banner','Marketing','A concise announcement and supporting image.',$split('Discover our latest offering','Describe your promotion.')),
            $starter('countdown','Launch countdown','Marketing','Configure a launch date and time.',$wrap('Coming soon',$block('countdown',['target'=>null,'offset'=>'+00:00','heading'=>'','expired_message'=>'','expired_behavior'=>'hide','show_days'=>1,'show_hours'=>1,'show_minutes'=>1,'show_seconds'=>1,'variant'=>'tiles','align'=>'center','gap'=>12,'button_when'=>'always']))),
            $starter('cta','Contact call to action','Marketing','Invite visitors to get in touch.',$cta('Let’s talk','Invite visitors to start a conversation.')),
            $starter('events','Upcoming events','Community','Configure upcoming event cards.',$wrap('Upcoming events',$event())),
            $starter('faq','FAQ accordion','Resources','Editable questions and answers.',$wrap('Frequently asked questions',$faq())),
            $starter('resources','Downloadable resources','Resources','Choose documents from the Document Library.',$wrap('Resources and downloads',$resources())),
        ];
    }
}
