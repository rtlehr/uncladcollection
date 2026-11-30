<?php
use App\Models\CmsDocument;
use App\Models\Permission;
use App\Models\User;
use App\Services\Cms\BlockRegistry;
use App\Services\Cms\LayoutValidator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
function resourceStaff(): User {
    test()->seed(\Database\Seeders\PermissionSeeder::class);
    $user=User::factory()->create(['email_verified_at'=>now()]);
    $user->permissions()->attach(Permission::whereIn('name',['view_admin','manage_public_pages'])->pluck('id'));
    return $user;
}
function resourceLayout(array $ids,array $settings=[]):array {
    return ['schema_version'=>1,'sections'=>[['id'=>(string)Str::uuid(),'columns'=>[['id'=>(string)Str::uuid(),'width'=>100,'blocks'=>[['id'=>(string)Str::uuid(),'type'=>'resources','settings'=>array_replace(['items'=>json_encode($ids),'layout'=>'cards','button_label'=>'Download','desktop_columns'=>3,'tablet_columns'=>2,'mobile_columns'=>1],$settings)]]]]]]];
}
function resourceUpload(array $override=[]):array {
    return array_replace(['title'=>'Brochure','description'=>'Information','category'=>'Guides','thumbnail_url'=>null,'access'=>'public','enabled'=>true,'file'=>UploadedFile::fake()->createWithContent('guide.txt','A sample text document.')],$override);
}
it('registers resources and validates document references and layouts',function(){
    expect(app(BlockRegistry::class)->available('resources'))->toBeTrue();
    $id=(string)Str::uuid();$l=resourceLayout([$id]);expect(app(LayoutValidator::class)->validate($l))->toEqual($l);
    foreach([resourceLayout(['invalid']),resourceLayout([$id,$id]),resourceLayout([],['layout'=>'invalid']),resourceLayout([],['mobile_columns'=>3])] as $bad) expect(fn()=>app(LayoutValidator::class)->validate($bad))->toThrow(ValidationException::class);
});
it('requires page management permission and stores files privately',function(){
    Storage::fake('cms-documents');
    $this->getJson('/admin/cms-documents/catalog')->assertUnauthorized();
    $this->actingAs(User::factory()->create(['email_verified_at'=>now()]))->post('/admin/cms-documents',resourceUpload())->assertForbidden();
    $this->actingAs(resourceStaff())->post('/admin/cms-documents',resourceUpload())->assertSessionHasNoErrors();
    $d=CmsDocument::sole();Storage::disk('cms-documents')->assertExists($d->path);
    $this->get('/admin/cms-documents')->assertOk()->assertInertia(fn(Assert $p)=>$p->component('Admin/Documents/Index')->where('documents.data.0.title','Brochure')->missing('documents.data.0.path'));
    $this->getJson('/admin/cms-documents/catalog')->assertOk()->assertJsonMissingPath('0.path');
    $this->post('/admin/cms-documents',resourceUpload(['file'=>UploadedFile::fake()->createWithContent('bad.exe','Executable')]))->assertSessionHasErrors('file');
    $this->assertDatabaseCount('cms_documents',1);
});
it('enforces live access restrictions on metadata and downloads',function(){
    Storage::fake('cms-documents');$this->actingAs(resourceStaff())->post('/admin/cms-documents',resourceUpload())->assertSessionHasNoErrors();
    $d=CmsDocument::sole();$url='/cms-documents/'.$d->public_id.'/download';$meta='/cms-documents/metadata?'.http_build_query(['ids'=>[$d->public_id]]);
    auth()->logout();$this->getJson('/cms-documents/metadata?ids%5B%5D=invalid')->assertUnprocessable();$this->getJson($meta)->assertOk()->assertJsonPath('0.title','Brochure')->assertJsonMissingPath('0.path');
    $this->get($url)->assertOk()->assertDownload('guide.txt');expect($d->fresh()->download_count)->toBe(1);
    $d->update(['access'=>'verified']);$this->get($url)->assertNotFound();$this->getJson($meta)->assertExactJson([]);
    $this->actingAs(User::factory()->create(['email_verified_at'=>null]))->get($url)->assertNotFound();
    $this->actingAs(User::factory()->create(['email_verified_at'=>now()]))->get($url)->assertOk();
    $d->update(['enabled'=>false]);$this->get($url)->assertNotFound();$this->getJson($meta)->assertExactJson([]);
});
it('replaces a file without changing the reference and removes the previous file',function(){
    Storage::fake('cms-documents');$this->actingAs(resourceStaff())->post('/admin/cms-documents',resourceUpload())->assertSessionHasNoErrors();
    $d=CmsDocument::sole();$old=$d->path;$uuid=$d->public_id;
    $this->post('/admin/cms-documents/'.$d->id,resourceUpload(['title'=>'Updated','file'=>UploadedFile::fake()->createWithContent('new.txt','Replacement document.')]))->assertSessionHasNoErrors();
    $d->refresh();expect($d->public_id)->toBe($uuid);expect($d->title)->toBe('Updated');Storage::disk('cms-documents')->assertMissing($old);Storage::disk('cms-documents')->assertExists($d->path);
    $this->get('/cms-documents/'.$uuid.'/download')->assertDownload('new.txt');
});
