<?php
use App\Services\Cms\BlockRegistry;
use App\Services\Cms\LayoutValidator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
function galleryTestLayout(string $type='gallery', array $items=[]): array {
 return ['schema_version'=>1,'sections'=>[['id'=>(string) Str::uuid(),'columns'=>[['id'=>(string) Str::uuid(),'width'=>100,'blocks'=>[['id'=>(string) Str::uuid(),'type'=>$type,'settings'=>['items'=>json_encode($items),'mode'=>'grid','desktop_columns'=>3,'tablet_columns'=>2,'mobile_columns'=>1,'gap'=>12,'ratio'=>'landscape','lightbox'=>1,'captions'=>1,'thumbnails'=>1]]]]]]]];
}
it('registers both gallery blocks and accepts safe images',function(){foreach(['gallery','carousel'] as $type){expect(app(BlockRegistry::class)->available($type))->toBeTrue();expect(app(LayoutValidator::class)->validate(galleryTestLayout($type,[['src'=>'/storage/photo.jpg','alt'=>'Photo','caption'=>'Caption']])))->toBeArray();}});
it('accepts an empty gallery draft',function(){expect(app(LayoutValidator::class)->validate(galleryTestLayout()))->toBeArray();});
it('rejects unsafe image URLs and unexpected item fields',function(){foreach([['src'=>'javascript:alert(1)','alt'=>'','caption'=>''],['src'=>'//evil.test/x','alt'=>'','caption'=>''],['src'=>'/photo.jpg','alt'=>'','caption'=>'','extra'=>1]] as $item){expect(fn()=>app(LayoutValidator::class)->validate(galleryTestLayout('gallery',[$item])))->toThrow(ValidationException::class);}});
it('rejects excess images and invalid responsive settings',function(){expect(fn()=>app(LayoutValidator::class)->validate(galleryTestLayout('gallery',array_fill(0,41,['src'=>'/photo.jpg','alt'=>'','caption'=>'']))))->toThrow(ValidationException::class);$layout=galleryTestLayout();$layout['sections'][0]['columns'][0]['blocks'][0]['settings']['mobile_columns']=3;expect(fn()=>app(LayoutValidator::class)->validate($layout))->toThrow(ValidationException::class);});
