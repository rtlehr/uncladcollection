<?php
use App\Services\Cms\BlockRegistry;
use App\Services\Cms\LayoutValidator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
function pricingBlockLayout(array $plans=[], array $overrides=[]): array {
    $settings=array_replace(['items'=>json_encode($plans),'desktop_columns'=>3,'tablet_columns'=>2,'mobile_columns'=>1,'gap'=>16,'align'=>'center','card_background'=>null,'accent_color'=>null],$overrides);
    return ['schema_version'=>1,'sections'=>[['id'=>(string) Str::uuid(),'columns'=>[['id'=>(string) Str::uuid(),'width'=>100,'blocks'=>[['id'=>(string) Str::uuid(),'type'=>'pricing_table','settings'=>$settings]]]]]]];
}
function pricingBlockPlan(array $overrides=[]): array {return array_replace(['name'=>'Standard','price'=>'$19','period'=>'/ month','description'=>'Example','features'=>[['label'=>'Downloads','included'=>true],['label'=>'Premium support','included'=>false]],'highlighted'=>true,'badge'=>'Popular','button_label'=>'Learn more','button_url'=>'/plans'],$overrides);}
it('registers pricing and accepts empty and populated plans',function(){
    expect(app(BlockRegistry::class)->available('pricing_table'))->toBeTrue();
    foreach([[],[pricingBlockPlan(),pricingBlockPlan(['price'=>'Contact us','button_url'=>'','button_label'=>''])]] as $plans){$layout=pricingBlockLayout($plans);expect(app(LayoutValidator::class)->validate($layout))->toEqual($layout);}
});
it('rejects unsafe pricing links and incomplete button settings',function(){
    foreach([['button_url'=>'javascript:alert(1)'],['button_url'=>'//evil.test/x'],['button_url'=>''],['button_label'=>'']] as $p) expect(fn()=>app(LayoutValidator::class)->validate(pricingBlockLayout([pricingBlockPlan($p)])))->toThrow(ValidationException::class);
});
it('validates plan and feature data and maximum counts',function(){
    foreach([['name'=>''],['price'=>''],['features'=>[['label'=>'','included'=>true]]],['features'=>[['label'=>'x','included'=>'bad']]],['features'=>array_fill(0,31,['label'=>'x','included'=>true])],['extra'=>true]] as $p) expect(fn()=>app(LayoutValidator::class)->validate(pricingBlockLayout([pricingBlockPlan($p)])))->toThrow(ValidationException::class);
    expect(fn()=>app(LayoutValidator::class)->validate(pricingBlockLayout(array_fill(0,9,pricingBlockPlan()))))->toThrow(ValidationException::class);
});
it('validates responsive pricing appearance settings',function(){
    foreach([['mobile_columns'=>3],['desktop_columns'=>0],['accent_color'=>'red'],['gap'=>41]] as $settings) expect(fn()=>app(LayoutValidator::class)->validate(pricingBlockLayout([],$settings)))->toThrow(ValidationException::class);
});
