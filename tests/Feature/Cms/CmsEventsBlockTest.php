<?php
use App\Services\Cms\BlockRegistry;
use App\Services\Cms\LayoutValidator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
function eventsBlockLayout(array $items=[],array $settings=[]):array {
    return ['schema_version'=>1,'sections'=>[['id'=>(string) Str::uuid(),'columns'=>[['id'=>(string) Str::uuid(),'width'=>100,'blocks'=>[['id'=>(string) Str::uuid(),'type'=>'events','settings'=>array_replace(['items'=>json_encode($items),'filter'=>'upcoming','sort'=>'date','desktop_columns'=>3,'tablet_columns'=>2,'mobile_columns'=>1,'gap'=>16,'card_background'=>null],$settings)]]]]]]];
}
function sampleCmsEvent(array $changes=[]):array {return array_replace(['title'=>'Workshop','description'=>'Details','start'=>'2027-04-01T12:00','end'=>'2027-04-01T14:00','offset'=>'-04:00','location'=>'Studio','src'=>'','alt'=>'','button_label'=>'Register','button_url'=>'/registration'],$changes);}
it('registers events and validates empty and configured layouts',function(){expect(app(BlockRegistry::class)->available('events'))->toBeTrue();foreach([[],[sampleCmsEvent()],[sampleCmsEvent(['end'=>''])]] as $items){$layout=eventsBlockLayout($items);expect(app(LayoutValidator::class)->validate($layout))->toEqual($layout);}});
it('rejects invalid event dates and reversed ranges',function(){foreach([['start'=>'2027-02-30T12:00'],['end'=>'2027-03-01T12:00'],['offset'=>'+14:15'],['offset'=>'-12:15']] as $changes)expect(fn()=>app(LayoutValidator::class)->validate(eventsBlockLayout([sampleCmsEvent($changes)])))->toThrow(ValidationException::class);});
it('rejects unsafe links and incomplete actions',function(){foreach([['src'=>'javascript:alert(1)'],['button_url'=>'//evil.test'],['button_label'=>''],['button_url'=>'']] as $changes)expect(fn()=>app(LayoutValidator::class)->validate(eventsBlockLayout([sampleCmsEvent($changes)])))->toThrow(ValidationException::class);});
it('validates event count and appearance options',function(){foreach([['filter'=>'bad'],['sort'=>'bad'],['mobile_columns'=>3],['gap'=>41]] as $settings)expect(fn()=>app(LayoutValidator::class)->validate(eventsBlockLayout([],$settings)))->toThrow(ValidationException::class);expect(fn()=>app(LayoutValidator::class)->validate(eventsBlockLayout(array_fill(0,31,sampleCmsEvent()))))->toThrow(ValidationException::class);});
