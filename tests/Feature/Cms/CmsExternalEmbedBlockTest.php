<?php
use App\Services\Cms\BlockRegistry;
use App\Services\Cms\LayoutValidator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
function externalEmbedLayout(array $settings=[]):array {
 return ['schema_version'=>1,'sections'=>[['id'=>(string) Str::uuid(),'columns'=>[['id'=>(string) Str::uuid(),'width'=>100,'blocks'=>[['id'=>(string) Str::uuid(),'type'=>'external_embed','settings'=>array_replace(['provider'=>'youtube','url'=>'','title'=>'','ratio'=>'16:9','height'=>450,'click_to_load'=>1,'autoplay'=>0],$settings)]]]]]]];
}
it('registers external embeds and accepts empty draft settings',function(){expect(app(BlockRegistry::class)->available('external_embed'))->toBeTrue();$l=externalEmbedLayout();expect(app(LayoutValidator::class)->validate($l))->toEqual($l);});
it('accepts approved provider URLs',function(){foreach(config('cms-embeds') as $key=>$provider){$l=externalEmbedLayout(['provider'=>$key,'url'=>$provider['example']]);expect(app(LayoutValidator::class)->validate($l))->toEqual($l);}});
it('rejects untrusted URLs, iframe code and mismatched providers',function(){foreach(['http://youtu.be/abcdefghijk','https://youtube.com.evil.test/watch?v=abcdefghijk','https://youtube.com@evil.test/watch?v=abcdefghijk','javascript:alert(1)','<iframe src="https://youtube.com"></iframe>','https://vimeo.com/123','https://youtu.be/abcdefghijk?redirect=https://evil.test'] as $url)expect(fn()=>app(LayoutValidator::class)->validate(externalEmbedLayout(['url'=>$url])))->toThrow(ValidationException::class);});
it('rejects invalid settings and permits existing disabled provider definitions',function(){foreach([['provider'=>'arbitrary'],['ratio'=>'bad'],['height'=>1001],['click_to_load'=>2],['autoplay'=>2]] as $settings)expect(fn()=>app(LayoutValidator::class)->validate(externalEmbedLayout($settings)))->toThrow(ValidationException::class);config(['cms-embeds.youtube.enabled'=>false]);$l=externalEmbedLayout(['url'=>'https://youtu.be/abcdefghijk']);expect(app(LayoutValidator::class)->validate($l))->toEqual($l);});

it('accepts direct sharing links with known tracking and timing parameters',function(){
 foreach([
  ['youtube','https://youtu.be/1jPkjKPKmJ4?si=QulJ7q9fXW7QZXkO'],
  ['youtube','https://www.youtube.com/watch?v=1jPkjKPKmJ4&t=42s&si=abc'],
  ['youtube','https://www.youtube.com/shorts/1jPkjKPKmJ4?feature=share&si=abc'],
  ['vimeo','https://vimeo.com/123456789?share=copy'],
  ['spotify','https://open.spotify.com/track/0123456789ABCDEFGHIJKL?si=abc&utm_source=copy-link'],
  ['soundcloud','https://soundcloud.com/artist/track?si=abc&utm_source=clipboard&utm_medium=text&utm_campaign=social_sharing'],
 ] as [$provider,$url]){$l=externalEmbedLayout(['provider'=>$provider,'url'=>$url]);expect(app(LayoutValidator::class)->validate($l))->toEqual($l);}
});
it('rejects unsafe or unsupported parameters even on known sharing URLs',function(){
 foreach(['https://youtu.be/1jPkjKPKmJ4?si=abc&redirect=https://evil.test','https://youtu.be/1jPkjKPKmJ4?t=-1','https://youtu.be/1jPkjKPKmJ4?si=abc#bad','https://youtu.be.evil.test/1jPkjKPKmJ4?si=abc','https://youtu.be/1jPkjKPKmJ4?si=abc&v=abcdefghijk'] as $url)expect(fn()=>app(LayoutValidator::class)->validate(externalEmbedLayout(['url'=>$url])))->toThrow(ValidationException::class);
});
