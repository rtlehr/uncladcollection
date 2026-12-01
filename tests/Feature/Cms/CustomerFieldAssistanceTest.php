<?php

use App\Models\AiFeatureAssignment;
use App\Models\AiProvider;
use App\Models\CmsForm;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

function customerAiFixture(): array {
    config(['customer-ai.customers'=>true,'customer-ai.guests'=>false,'customer-ai.hourly'=>6,'customer-ai.daily'=>20,'customer-ai.installation_daily'=>100]);
    $provider=AiProvider::create(['name'=>'Customer test','slug'=>'customer-test','driver'=>'openai','base_url'=>'https://customer.example.test/v1','default_model'=>'test-model','connect_timeout_seconds'=>1,'timeout_seconds'=>1,'retry_times'=>0,'is_enabled'=>true]);
    AiFeatureAssignment::create(['feature'=>'customer_field_assistance','primary_provider_id'=>$provider->id]);
    $form=CmsForm::create(['name'=>'AI form','public_id'=>(string)Str::uuid(),'revision'=>1,'published_revision'=>1]);
    $id=(string)Str::uuid();
    $form->versions()->create(['revision'=>1,'definition'=>['title'=>'Test','instructions'=>'','success'=>'Thanks','submit_label'=>'Send','fields'=>[['id'=>$id,'type'=>'textarea','label'=>'Message','required'=>false,'options'=>[],'ai_actions'=>['rewrite'],'ai_instructions'=>'Keep facts unchanged']]]]);
    Http::fake(['https://customer.example.test/v1/chat/completions'=>Http::response(['choices'=>[['message'=>['content'=>'Suggested message']]],'model'=>'test-model'])]);
    Http::preventStrayRequests();
    return ['/cms-forms/'.$form->public_id.'/ai-assistance',['revision'=>1,'field_id'=>$id,'action'=>'rewrite','text'=>'My message']];
}

it('requires customer access and denies guests by default', function(){
    [$url,$payload]=customerAiFixture();
    $this->postJson($url,$payload)->assertForbidden();
    $this->actingAs(User::factory()->create(['email_verified_at'=>now()]));
    config(['customer-ai.customers'=>false]);
    $this->postJson($url,$payload)->assertForbidden();
    Http::assertNothingSent();
});

it('uses the published field policy and separate assigned provider', function(){
    [$url,$payload]=customerAiFixture();
    $this->actingAs(User::factory()->create(['email_verified_at'=>now()]));
    $this->postJson($url,array_replace($payload,['action'=>'expand']))->assertForbidden();
    $this->postJson($url,array_replace($payload,['revision'=>2]))->assertConflict();
    Http::assertNothingSent();
    $this->postJson($url,$payload)->assertOk()->assertExactJson(['text'=>'Suggested message']);
    Http::assertSent(fn($r)=>str_contains($r['messages'][0]['content'],'Keep facts unchanged'));
    $this->assertDatabaseCount('cms_form_submissions',0);
});

it('enforces installation request quota even for permitted guests', function(){
    [$url,$payload]=customerAiFixture();
    config(['customer-ai.guests'=>true,'customer-ai.installation_daily'=>1]);
    $this->postJson($url,$payload)->assertOk();
    $this->postJson($url,$payload)->assertStatus(429);
    Http::assertSentCount(1);
});


it('blocks configured customer and guest assistance when the master AI feature is disabled', function () {
    [$url, $payload] = customerAiFixture();
    config(['customer-ai.guests' => true, 'customer-ai.support' => true]);
    \Illuminate\Support\Facades\DB::table('marketplace_features')->updateOrInsert(
        ['feature' => 'ai_integration'],
        ['enabled' => false, 'created_at' => now(), 'updated_at' => now()]
    );
    $this->postJson($url, $payload)->assertForbidden();
    $this->actingAs(User::factory()->create(['email_verified_at' => now()]));
    $this->postJson($url, $payload)->assertForbidden();
    $this->postJson('/support/ai-assistance', ['action' => 'rewrite', 'text' => 'Sample'])->assertForbidden();
    Http::assertNothingSent();
});

it('honors saved administration settings over environment defaults', function () {
    [$url, $payload] = customerAiFixture();
    $settings = app(\App\Services\Ai\AiAdministrationSettings::class);
    $settings->save(array_replace($settings->all(), ['guests' => true, 'installation_daily' => 1]));
    $this->postJson($url, $payload)->assertOk();
    $this->postJson($url, $payload)->assertStatus(429);
    $settings->save(array_replace($settings->all(), ['customers' => false]));
    $this->postJson($url, $payload)->assertForbidden();
    Http::assertSentCount(1);
});
