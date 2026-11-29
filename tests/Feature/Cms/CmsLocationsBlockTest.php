<?php
use App\Services\Cms\BlockRegistry;
use App\Services\Cms\LayoutValidator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
function locationsBlockLayout(array $items=[],array $settings=[]):array {
 return ['schema_version'=>1,'sections'=>[['id'=>(string) Str::uuid(),'columns'=>[['id'=>(string) Str::uuid(),'width'=>100,'blocks'=>[['id'=>(string) Str::uuid(),'type'=>'locations','settings'=>array_replace(['items'=>json_encode($items),'layout'=>'details','provider'=>'osm','height'=>350,'zoom'=>14,'click_to_load'=>1],$settings)]]]]]]];
}
function sampleCmsLocation(array $changes=[]):array{return array_replace(['name'=>'Workshop','address'=>'123 Main Street','latitude'=>'','longitude'=>'','phone'=>'','hours'=>'','description'=>''],$changes);}
it('registers locations and validates empty and address layouts',function(){expect(app(BlockRegistry::class)->available('locations'))->toBeTrue();foreach([[],[sampleCmsLocation()]] as $items){$l=locationsBlockLayout($items);expect(app(LayoutValidator::class)->validate($l))->toEqual($l);}});
it('accepts paired coordinates including zero',function(){$l=locationsBlockLayout([sampleCmsLocation(['address'=>'','latitude'=>'0','longitude'=>'0'])]);expect(app(LayoutValidator::class)->validate($l))->toEqual($l);});
it('rejects invalid and incomplete coordinates',function(){foreach([['latitude'=>'86','longitude'=>'0'],['latitude'=>'0','longitude'=>'181'],['latitude'=>'1'],['address'=>'']] as $changes)expect(fn()=>app(LayoutValidator::class)->validate(locationsBlockLayout([sampleCmsLocation($changes)])))->toThrow(ValidationException::class);});
it('rejects invalid settings and oversized location lists',function(){foreach([['provider'=>'unknown'],['layout'=>'bad'],['height'=>701],['zoom'=>19],['click_to_load'=>2]] as $settings)expect(fn()=>app(LayoutValidator::class)->validate(locationsBlockLayout([],$settings)))->toThrow(ValidationException::class);expect(fn()=>app(LayoutValidator::class)->validate(locationsBlockLayout(array_fill(0,21,sampleCmsLocation()))))->toThrow(ValidationException::class);});
