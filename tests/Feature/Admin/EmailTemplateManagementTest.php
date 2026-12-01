<?php

use App\Models\EmailTemplate;
use App\Models\Permission;
use App\Models\User;
use Database\Seeders\EmailTemplateSeeder;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->seed(EmailTemplateSeeder::class);
});

function communicationsAdmin(): User
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    $permissions = collect([
        ['name' => 'view_admin', 'label' => 'View Admin Area'],
        ['name' => 'manage_communications', 'label' => 'Manage Communications'],
    ])->map(fn (array $item) => Permission::query()->firstOrCreate(
        ['name' => $item['name']],
        ['label' => $item['label'], 'group_name' => 'Administration', 'description' => $item['label'].'.'],
    ));
    $user->permissions()->syncWithoutDetaching($permissions->pluck('id')->all());

    return $user;
}

it('allows an authorized administrator to view email templates', function () {
    $this->actingAs(communicationsAdmin())
        ->get('/admin/communications/email-templates')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Communications/EmailTemplates/Index')
            ->has('templates', EmailTemplate::query()->count()));
});

it('creates a revision when an email template is updated', function () {
    $template = EmailTemplate::query()->where('key', 'account.welcome')->firstOrFail();

    $this->actingAs(communicationsAdmin())
        ->put("/admin/communications/email-templates/{$template->id}", [
            'subject' => 'A new welcome subject',
            'preview_text' => 'Welcome preview',
            'body_html' => '<p>Hello {{ customer_name }}</p>',
            'body_text' => 'Hello {{ customer_name }}',
            'is_active' => true,
        ])
        ->assertRedirect();

    expect($template->fresh()->subject)->toBe('A new welcome subject')
        ->and($template->revisions()->count())->toBe(1);
});

it('prevents required variables from being removed', function () {
    $template = EmailTemplate::query()->where('key', 'account.verify_email')->firstOrFail();

    $this->actingAs(communicationsAdmin())
        ->put("/admin/communications/email-templates/{$template->id}", [
            'subject' => 'Verify your email',
            'preview_text' => 'Verify',
            'body_html' => '<p>No secure link here.</p>',
            'body_text' => 'No secure link here.',
            'is_active' => true,
        ])
        ->assertSessionHasErrors('body_html');
});

it('can send a test email from an editable template', function () {
    Mail::fake();
    $template = EmailTemplate::query()->where('key', 'account.welcome')->firstOrFail();

    $this->actingAs(communicationsAdmin())
        ->post("/admin/communications/email-templates/{$template->id}/test", [
            'email' => 'owner@example.com',
        ])
        ->assertRedirect();

    Mail::assertSent(App\Mail\RenderedTemplateMail::class);
    $this->assertDatabaseHas('email_delivery_logs', [
        'template_key' => 'account.welcome',
        'recipient_email' => 'owner@example.com',
        'status' => 'sent',
    ]);
});

it('previews unsaved email content using sample data without sending or saving', function () {
    Mail::fake();
    $template = EmailTemplate::query()->where('key', 'account.welcome')->firstOrFail();
    $response = $this->actingAs(communicationsAdmin())->postJson("/admin/communications/email-templates/{$template->id}/preview", [
        'subject' => 'Draft for {{ customer_name }}',
        'preview_text' => 'Sample preview',
        'body_html' => '<p>Draft content for {{ customer_name }}</p>',
        'body_text' => 'Draft text for {{ customer_name }}',
    ])->assertOk()->assertJsonPath('subject', 'Draft for Sample Member')->assertJsonPath('previewText', 'Sample preview');
    expect($response->json('html'))->toContain('Draft content for Sample Member')->toContain('Content-Security-Policy');
    expect($response->json('text'))->toContain('Draft text for Sample Member');
    expect($template->fresh()->subject)->toBe($template->subject)->and($template->revisions()->count())->toBe(0);
    Mail::assertNothingSent();
});

it('isolates active content and remote resources in the browser preview', function () {
    $template = EmailTemplate::query()->where('key', 'account.welcome')->firstOrFail();
    $response = $this->actingAs(communicationsAdmin())->postJson("/admin/communications/email-templates/{$template->id}/preview", [
        'subject' => 'Draft',
        'body_html' => '<p onclick="alert(1)">Visible</p><script>alert(1)</script><img src="https://remote.example/image.png"><a href="https://remote.example">Link</a><meta http-equiv="refresh" content="0;url=https://remote.example">',
    ])->assertOk();
    expect($response->json('html'))->toContain('Visible')->toContain('Link')->not->toContain('onclick=')->not->toContain('<script')->not->toContain('remote.example');
});

it('reports missing and unknown variables in a preview and refuses invalid draft delivery', function () {
    Mail::fake();
    $template = EmailTemplate::query()->where('key', 'account.verify_email')->firstOrFail();
    $draft = ['subject' => 'Draft', 'body_html' => '<p>{{ misspelled_name }}</p>'];
    $base = "/admin/communications/email-templates/{$template->id}";
    $this->actingAs(communicationsAdmin())->postJson($base.'/preview', $draft)->assertOk()
        ->assertJsonPath('problems.missing.0', 'verification_url')->assertJsonPath('problems.unknown.0', 'misspelled_name');
    $this->postJson($base.'/test', ['email' => 'owner@example.com', 'draft' => $draft])->assertUnprocessable()->assertJsonValidationErrors('email');
    Mail::assertNothingSent();
});

it('sends current draft content without persisting changes', function () {
    Mail::fake();
    $template = EmailTemplate::query()->where('key', 'account.welcome')->firstOrFail();
    $this->actingAs(communicationsAdmin())->post("/admin/communications/email-templates/{$template->id}/test", [
        'email' => 'owner@example.com',
        'draft' => ['subject' => 'Draft for {{ customer_name }}', 'body_html' => '<p>Unsaved draft</p>'],
    ])->assertRedirect();
    Mail::assertSent(App\Mail\RenderedTemplateMail::class, fn ($mail) => $mail->rendered->subject === 'Draft for Sample Member' && $mail->rendered->html === '<p>Unsaved draft</p>');
    expect($template->fresh()->subject)->toBe($template->subject)->and($template->revisions()->count())->toBe(0);
});

it('rejects unknown variables when saving an email template', function () {
    $template = EmailTemplate::query()->where('key', 'account.welcome')->firstOrFail();
    $this->actingAs(communicationsAdmin())->putJson("/admin/communications/email-templates/{$template->id}", [
        'subject' => 'Draft {{ unknown_variable }}', 'body_html' => '<p>Draft</p>', 'is_active' => true,
    ])->assertUnprocessable()->assertJsonValidationErrors('body_html');
    expect($template->fresh()->subject)->toBe($template->subject);
});
