<?php
use App\Services\Cms\BlockRegistry;
use App\Services\Cms\LayoutValidator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
function countdownBlockLayout(array $overrides=[]): array {
    $settings=array_replace(['target'=>null,'offset'=>'+00:00','heading'=>'','expired_message'=>'Ended','expired_behavior'=>'message','show_days'=>1,'show_hours'=>1,'show_minutes'=>1,'show_seconds'=>1,'variant'=>'tiles','align'=>'center','gap'=>12,'number_color'=>null,'tile_background'=>null,'button_label'=>'','button_url'=>'','button_when'=>'always'],$overrides);
    return ['schema_version'=>1,'sections'=>[['id'=>(string) Str::uuid(),'columns'=>[['id'=>(string) Str::uuid(),'width'=>100,'blocks'=>[['id'=>(string) Str::uuid(),'type'=>'countdown','settings'=>$settings]]]]]]];
}
it('registers countdown and accepts unconfigured and configured targets',function(){
    expect(app(BlockRegistry::class)->available('countdown'))->toBeTrue();
    foreach([[],['target'=>'2027-01-01T00:00','offset'=>'-05:00'],['target'=>'2028-02-29T12:30','offset'=>'+05:45']] as $settings){$layout=countdownBlockLayout($settings);expect(app(LayoutValidator::class)->validate($layout))->toEqual($layout);}
});
it('rejects invalid countdown dates and UTC offsets',function(){
    foreach([['target'=>'2027-02-30T12:00'],['target'=>'2027-01-01T25:00'],['target'=>'2027-01-01'],['target'=>'0001-01-01T00:00'],['offset'=>'+14:15'],['offset'=>'-12:15'],['offset'=>'+05:01']] as $settings) expect(fn()=>app(LayoutValidator::class)->validate(countdownBlockLayout($settings)))->toThrow(ValidationException::class);
});
it('validates countdown units and appearance',function(){
    foreach([['show_days'=>0,'show_hours'=>0,'show_minutes'=>0,'show_seconds'=>0],['show_days'=>2],['variant'=>'bad'],['gap'=>41],['number_color'=>'red'],['expired_behavior'=>'redirect']] as $settings) expect(fn()=>app(LayoutValidator::class)->validate(countdownBlockLayout($settings)))->toThrow(ValidationException::class);
});
it('accepts valid countdown action links and rejects unsafe or incomplete actions',function(){
    $layout=countdownBlockLayout(['button_label'=>'Register','button_url'=>'/register','button_when'=>'before']);expect(app(LayoutValidator::class)->validate($layout))->toEqual($layout);
    foreach([['button_label'=>'Register'],['button_url'=>'/register'],['button_label'=>'Register','button_url'=>'javascript:alert(1)'],['button_label'=>'Register','button_url'=>'//evil.test'],['button_when'=>'bad']] as $settings) expect(fn()=>app(LayoutValidator::class)->validate(countdownBlockLayout($settings)))->toThrow(ValidationException::class);
});
