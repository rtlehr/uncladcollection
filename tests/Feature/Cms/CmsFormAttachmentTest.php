<?php
use App\Models\CmsForm;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
function attachmentForm(bool $required=true): array {
    $field=(string)Str::uuid();
    $f=CmsForm::create(['name'=>'Uploads','public_id'=>(string)Str::uuid(),'revision'=>1,'published_revision'=>1]);
    $f->versions()->create(['revision'=>1,'definition'=>['title'=>'Uploads','instructions'=>'','success'=>'Thanks','submit_label'=>'Send','fields'=>[['id'=>$field,'type'=>'file','label'=>'Attachment','required'=>$required,'options'=>[],'file_types'=>['pdf'],'file_max_mb'=>1,'file_max_count'=>1]]]]);
    return [$f,$field];
}
it('stores attachments privately and downloads only for authorized submission viewers',function(){
    Storage::fake('cms-form-attachments');[$f,$key]=attachmentForm();
    $file=UploadedFile::fake()->createWithContent('test.pdf',"%PDF-1.4\n%%EOF\n");
    $this->post('/cms-forms/'.$f->public_id,['revision'=>1,'answers'=>[],'attachments'=>[$key=>[$file]]],['Accept'=>'application/json'])->assertCreated();
    $row=DB::table('cms_form_attachments')->first();Storage::disk('cms-form-attachments')->assertExists($row->path);
    $url='/admin/cms-forms/submissions/'.$row->cms_form_submission_id.'/attachments/'.$row->id;
    $this->actingAs(submissionStaff(['manage_cms_forms']))->get($url)->assertForbidden();
    $this->actingAs(submissionStaff(['view_cms_form_submissions']))->get($url)->assertOk()->assertDownload('test.pdf');
    $this->get('/admin/cms-forms/submissions/'.$row->cms_form_submission_id.'/attachments/'.($row->id+1))->assertNotFound();
});
it('rejects missing files and disallowed file types without storing a submission',function(){
    Storage::fake('cms-form-attachments');[$f,$key]=attachmentForm();$url='/cms-forms/'.$f->public_id;
    $this->postJson($url,['revision'=>1,'answers'=>[]])->assertUnprocessable();
    $this->post($url,['revision'=>1,'answers'=>[],'attachments'=>[$key=>[UploadedFile::fake()->createWithContent('bad.exe','not a pdf')]]],['Accept'=>'application/json'])->assertUnprocessable();
    $this->assertDatabaseCount('cms_form_submissions',0);$this->assertDatabaseCount('cms_form_attachments',0);
});
it('rejects unknown file fields and forged filename answers',function(){
    Storage::fake('cms-form-attachments');[$f,$key]=attachmentForm(false);$url='/cms-forms/'.$f->public_id;
    $this->postJson($url,['revision'=>1,'answers'=>[$key=>'fake.pdf']])->assertUnprocessable();
    $this->post($url,['revision'=>1,'answers'=>[],'attachments'=>[(string)Str::uuid()=>[UploadedFile::fake()->createWithContent('test.pdf',"%PDF-1.4\n%%EOF\n")]]],['Accept'=>'application/json'])->assertUnprocessable();
    $this->assertDatabaseCount('cms_form_attachments',0);
});

it('rolls back a submission when attachment storage returns failure', function () {
    [$form,$key]=attachmentForm();
    $disk=\Mockery::mock(\Illuminate\Filesystem\FilesystemAdapter::class);
    $disk->shouldReceive('putFileAs')->once()->andReturn(false);
    $disk->shouldReceive('delete')->once()->andReturn(true);
    Storage::shouldReceive('disk')->with('cms-form-attachments')->andReturn($disk);
    $file=UploadedFile::fake()->createWithContent('test.pdf',"%PDF-1.4\n%%EOF\n");
    $this->post('/cms-forms/'.$form->public_id,['revision'=>1,'answers'=>[],'attachments'=>[$key=>[$file]]],['Accept'=>'application/json'])->assertStatus(503);
    $this->assertDatabaseCount('cms_form_submissions',0);
    $this->assertDatabaseCount('cms_form_attachments',0);
    expect((int)$form->fresh()->accepted_submissions)->toBe(0);
});
