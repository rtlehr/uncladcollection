<?php
use App\Models\CmsForm;
use App\Models\User;
use App\Models\Role;
use App\Models\Permission;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
function managedSubmission(): array {
    $f=CmsForm::create(['name'=>'Current title','public_id'=>(string)Str::uuid(),'revision'=>2,'published_revision'=>2]);
    $key=(string)Str::uuid();
    $v=$f->versions()->create(['revision'=>1,'definition'=>['title'=>'Old form','fields'=>[['id'=>$key,'type'=>'text','label'=>'Original label']]]]);
    $id=DB::table('cms_form_submissions')->insertGetId(['cms_form_version_id'=>$v->id,'answers'=>json_encode([$key=>'=2+2']),'created_at'=>now(),'updated_at'=>now()]);
    return [$f,$id];
}
function submissionStaff(array $permissions): User {
    test()->seed(\Database\Seeders\PermissionSeeder::class);
    $u=User::factory()->create(['email_verified_at'=>now()]);
    $u->permissions()->attach(Permission::whereIn('name',array_merge(['view_admin'],$permissions))->pluck('id'));
    return $u;
}
it('shows original revision labels and filters unread submissions',function(){
    [$f,$id]=managedSubmission();$this->actingAs(submissionStaff(['view_cms_form_submissions']));
    $this->get('/admin/cms-forms/submissions?form='.$f->id.'&unread=1')->assertOk()->assertInertia(fn(Assert $p)=>$p->component('Admin/Forms/Submissions')->where('submissions.total',1)->missing('submissions.data.0.answers'));
    $this->get('/admin/cms-forms/submissions/'.$id)->assertOk()->assertInertia(fn(Assert $p)=>$p->component('Admin/Forms/SubmissionDetail')->where('title','Old form')->where('answers.0.label','Original label')->where('answers.0.value','=2+2'));
});
it('requires distinct permissions to view manage and export submissions',function(){
    [$f,$id]=managedSubmission();$base='/admin/cms-forms/submissions';
    $this->actingAs(submissionStaff(['manage_cms_forms']))->get($base)->assertForbidden();
    $this->actingAs(submissionStaff(['view_cms_form_submissions']))->get($base)->assertOk();
    $this->patch($base.'/'.$id,['status'=>'completed'])->assertForbidden();
    $this->post($base.'/'.$id.'/notes',['body'=>'Private'])->assertForbidden();
    $this->get($base.'/export')->assertForbidden();
});
it('updates status and read state and appends private notes',function(){
    [$f,$id]=managedSubmission();$url='/admin/cms-forms/submissions/'.$id;
    $this->actingAs(submissionStaff(['view_cms_form_submissions','manage_cms_form_submissions']));
    $this->patch($url,['status'=>'completed','read'=>true])->assertSessionHasNoErrors();
    $this->post($url.'/notes',['body'=>'Reviewed'])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('cms_form_submissions',['id'=>$id,'status'=>'completed']);
    expect(DB::table('cms_form_submissions')->where('id',$id)->value('read_at'))->not->toBeNull();
    $this->assertDatabaseHas('cms_form_submission_notes',['cms_form_submission_id'=>$id,'body'=>'Reviewed']);
});
it('exports original answers as formula-safe CSV',function(){
    [$f,$id]=managedSubmission();$this->actingAs(submissionStaff(['view_cms_form_submissions','export_cms_form_submissions']));
    $response=$this->get('/admin/cms-forms/submissions/export?form='.$f->id)->assertOk()->assertDownload('form-submissions.csv');
    expect($response->streamedContent())->toContain('Original label')->toContain("'=2+2");
});
