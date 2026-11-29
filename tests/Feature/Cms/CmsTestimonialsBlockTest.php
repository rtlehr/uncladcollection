<?php
use App\Services\Cms\BlockRegistry;
use App\Services\Cms\LayoutValidator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
function testimonialLayout(array $items=[], array $overrides=[]): array {
    $settings=array_replace(['items'=>json_encode($items),'desktop_columns'=>3,'tablet_columns'=>2,'mobile_columns'=>1,'gap'=>16,'align'=>'left','variant'=>'card','show_rating'=>1,'show_avatar'=>1,'card_background'=>null,'rating_color'=>null],$overrides);
    return ['schema_version'=>1,'sections'=>[['id'=>(string) Str::uuid(),'columns'=>[['id'=>(string) Str::uuid(),'width'=>100,'blocks'=>[['id'=>(string) Str::uuid(),'type'=>'testimonials','settings'=>$settings]]]]]]];
}
function testimonialItem(array $overrides=[]): array {return array_replace(['quote'=>'A genuine quotation','name'=>'Customer','role'=>'','src'=>'','rating'=>null],$overrides);}
it('registers testimonials and accepts empty or populated blocks',function(){
    expect(app(BlockRegistry::class)->available('testimonials'))->toBeTrue();
    foreach([[],[testimonialItem(),testimonialItem(['src'=>'/storage/avatar.jpg','rating'=>5])]] as $items){$layout=testimonialLayout($items);expect(app(LayoutValidator::class)->validate($layout))->toEqual($layout);}
});
it('rejects unsafe testimonial image URLs and unexpected fields',function(){
    foreach([['src'=>'javascript:alert(1)'],['src'=>'//evil.test/x'],['extra'=>true]] as $item) expect(fn()=>app(LayoutValidator::class)->validate(testimonialLayout([testimonialItem($item)])))->toThrow(ValidationException::class);
});
it('rejects missing quotations, invalid ratings and excessive testimonials',function(){
    foreach([['quote'=>''],['name'=>''],['rating'=>6],['rating'=>0]] as $item) expect(fn()=>app(LayoutValidator::class)->validate(testimonialLayout([testimonialItem($item)])))->toThrow(ValidationException::class);
    expect(fn()=>app(LayoutValidator::class)->validate(testimonialLayout(array_fill(0,21,testimonialItem()))))->toThrow(ValidationException::class);
});
it('validates responsive testimonial appearance settings',function(){
    foreach([['mobile_columns'=>3],['variant'=>'unknown'],['rating_color'=>'red'],['gap'=>41]] as $settings) expect(fn()=>app(LayoutValidator::class)->validate(testimonialLayout([],$settings)))->toThrow(ValidationException::class);
});
