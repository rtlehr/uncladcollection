<?php

use App\Models\CmsDocument;
use App\Models\CmsForm;
use App\Models\PublicPage;
use App\Models\Role;
use App\Models\User;
use App\Services\Cms\PageVersionService;
use App\Services\MarketplaceFeatureService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

function cmsIntegrationAdmin(): User
{
    test()->seed(PermissionSeeder::class);
    test()->seed(RoleSeeder::class);
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->roles()->attach(Role::where('name', 'admin')->firstOrFail()->id);
    return $user;
}

function cmsIntegrationLayout(string $text): array
{
    return ['schema_version' => 1, 'sections' => [[
        'id' => (string) Str::uuid(), 'columns' => [[
            'id' => (string) Str::uuid(), 'width' => 100, 'blocks' => [[
                'id' => (string) Str::uuid(), 'type' => 'heading',
                'settings' => ['text' => $text, 'level' => 2],
            ]],
        ]],
    ]]];
}

it('publishes a portable template with resolved shared styling and keeps its later edits private', function () {
    $admin = cmsIntegrationAdmin();
    $this->actingAs($admin)->withoutVite();
    $style = ['name' => 'Integration style', 'scope' => 'Section', 'design' => [
        'desktop' => ['backgroundColor' => '#123456'], 'tablet' => [], 'mobile' => ['fontSize' => 18],
    ]];
    $styleId = $this->postJson(route('admin.cms-style-presets.store'), $style)->assertCreated()->json('id');
    $this->postJson(route('admin.cms-style-presets.share', $styleId))->assertOk();
    $layout = cmsIntegrationLayout('Portable content');
    $layout['sections'][0]['style_preset_id'] = $styleId;
    $category = $this->postJson(route('admin.cms-templates.categories.store'), ['name' => 'Integration'])->assertOk()->json('id');
    $id = $this->postJson(route('admin.cms-templates.store'), [
        'name' => 'Original page', 'scope' => 'page', 'layout' => $layout,
        'category_id' => $category, 'tags' => ['portable'],
    ])->assertCreated()->json('id');
    $package = $this->getJson(route('admin.cms-templates.export', $id))->assertOk()->json();
    $imported = $this->postJson(route('admin.cms-templates.import'), ['package' => $package, 'name' => 'Imported page'])
        ->assertCreated()->assertJsonPath('category', 'Integration')->assertJsonPath('tags.0', 'portable')
        ->assertJsonMissingPath('layout.sections.0.style_preset_id')->json();
    $page = PublicPage::factory()->create();
    $versions = app(PageVersionService::class);
    $draft = $versions->saveDraft($page, $admin, $imported['layout'], null);
    $this->post(route('admin.public-pages.builder.publish', $page), ['expected_draft_id' => $draft->id])->assertRedirect()->assertSessionHasNoErrors();
    $style['design']['desktop']['backgroundColor'] = '#654321';
    $this->putJson(route('admin.cms-style-presets.update', $styleId), $style)->assertOk();
    $changed = $imported['layout'];
    $changed['sections'][0]['columns'][0]['blocks'][0]['settings']['text'] = 'Private edit';
    $versions->saveDraft($page, $admin, $changed, $draft->id);
    auth()->logout();
    $this->get('/'.$page->slug)->assertOk()->assertInertia(fn (Assert $view) => $view
        ->component('PublicPages/Cms')->where('layout.sections.0.style.backgroundColor', '#123456')
        ->where('layout.sections.0.responsive.mobile.style.fontSize', 18)
        ->where('layout.sections.0.columns.0.blocks.0.settings.text', 'Portable content'));
});

it('resolves a shared style across the active homepage and footer without leaking draft content', function () {
    $admin = cmsIntegrationAdmin();
    $this->actingAs($admin)->withoutVite();
    $style = ['name' => 'Site wide style', 'scope' => 'Section', 'design' => [
        'desktop' => ['backgroundColor' => '#123456'], 'tablet' => [], 'mobile' => ['fontSize' => 18],
    ]];
    $id = $this->postJson(route('admin.cms-style-presets.store'), $style)->assertCreated()->json('id');
    $this->postJson(route('admin.cms-style-presets.share', $id))->assertOk();
    $versions = app(PageVersionService::class);
    $home = PublicPage::factory()->create();
    $footer = PublicPage::factory()->create();
    foreach ([[$home, 'Live homepage', 'homepage'], [$footer, 'Live footer', 'footer']] as [$page, $text, $target]) {
        $layout = cmsIntegrationLayout($text);
        $layout['sections'][0]['style_preset_id'] = $id;
        $draft = $versions->saveDraft($page, $admin, $layout, null);
        $versions->publishDraft($page, $admin, $draft->id);
        $this->post(route('admin.site-settings.'.$target.'.activate'), ['public_page_id' => $page->id, 'expected_page_id' => null])->assertRedirect()->assertSessionHasNoErrors();
        $layout['sections'][0]['columns'][0]['blocks'][0]['settings']['text'] = 'Unpublished '.$target;
        $versions->saveDraft($page, $admin, $layout, $draft->id);
    }
    $style['design']['desktop']['backgroundColor'] = '#654321';
    $style['design']['mobile']['fontSize'] = 24;
    $this->putJson(route('admin.cms-style-presets.update', $id), $style)->assertOk();
    auth()->logout();
    $this->get('/')->assertOk()->assertInertia(fn (Assert $view) => $view->component('PublicPages/Cms')
        ->where('layout.sections.0.style.backgroundColor', '#654321')
        ->where('layout.sections.0.responsive.mobile.style.fontSize', 24)
        ->where('layout.sections.0.columns.0.blocks.0.settings.text', 'Live homepage')
        ->where('cms_footer.layout.sections.0.style.backgroundColor', '#654321')
        ->where('cms_footer.layout.sections.0.responsive.mobile.style.fontSize', 24)
        ->where('cms_footer.layout.sections.0.columns.0.blocks.0.settings.text', 'Live footer'));
});

it('enforces live form and document restrictions independently of a published page revision', function () {
    $admin = cmsIntegrationAdmin();
    $this->actingAs($admin)->withoutVite();
    Storage::fake('cms-documents');
    $this->post('/admin/cms-documents', [
        'title' => 'Integration guide', 'description' => 'Guide', 'category' => 'Guides',
        'thumbnail_url' => null, 'access' => 'public', 'enabled' => true,
        'file' => UploadedFile::fake()->createWithContent('guide.txt', 'Integration guide content.'),
    ])->assertSessionHasNoErrors();
    $document = CmsDocument::sole();
    $field = (string) Str::uuid();
    $form = CmsForm::create(['name' => 'Integration contact', 'public_id' => (string) Str::uuid(), 'revision' => 1, 'published_revision' => 1]);
    $revision = $form->versions()->create(['revision' => 1, 'definition' => [
        'title' => 'Contact', 'instructions' => '', 'success' => 'Thanks', 'submit_label' => 'Send',
        'fields' => [['id' => $field, 'type' => 'text', 'label' => 'Name', 'required' => true, 'options' => []]],
    ]]);
    $layout = cmsIntegrationLayout('Resources and contact');
    $layout['sections'][0]['columns'][0]['blocks'][] = ['id' => (string) Str::uuid(), 'type' => 'form', 'settings' => ['form_id' => $form->public_id]];
    $layout['sections'][0]['columns'][0]['blocks'][] = ['id' => (string) Str::uuid(), 'type' => 'resources', 'settings' => [
        'items' => json_encode([$document->public_id]), 'layout' => 'cards', 'button_label' => 'Download',
        'desktop_columns' => 3, 'tablet_columns' => 2, 'mobile_columns' => 1,
    ]];
    $page = PublicPage::factory()->create();
    $versions = app(PageVersionService::class);
    $draft = $versions->saveDraft($page, $admin, $layout, null);
    $published = $versions->publishDraft($page, $admin, $draft->id);
    auth()->logout();
    $formUrl = '/cms-forms/'.$form->public_id;
    $download = '/cms-documents/'.$document->public_id.'/download';
    $metadata = '/cms-documents/metadata?'.http_build_query(['ids' => [$document->public_id]]);
    $this->get('/'.$page->slug)->assertOk()->assertInertia(fn (Assert $view) => $view
        ->where('layout.sections.0.columns.0.blocks.1.settings.form_id', $form->public_id)
        ->where('layout.sections.0.columns.0.blocks.2.settings.items', json_encode([$document->public_id])));
    $this->getJson($formUrl)->assertOk()->assertJsonPath('revision', 1);
    $this->postJson($formUrl, ['revision' => 1, 'answers' => [$field => 'Visitor']])->assertCreated();
    $this->assertDatabaseHas('cms_form_submissions', ['cms_form_version_id' => $revision->id]);
    $this->get($download)->assertOk()->assertDownload('guide.txt');
    $document->update(['access' => 'verified']);
    $this->get($download)->assertNotFound();
    $this->getJson($metadata)->assertExactJson([]);
    app(MarketplaceFeatureService::class)->update('forms', false, $admin->id);
    $this->getJson($formUrl)->assertNotFound();
    $this->postJson($formUrl, ['revision' => 1, 'answers' => [$field => 'Blocked']])->assertNotFound();
    $this->get('/'.$page->slug)->assertOk();
    $this->assertDatabaseCount('cms_form_submissions', 1);
    expect($versions->latestPublished($page)->id)->toBe($published->id);
    app(MarketplaceFeatureService::class)->update('forms', true, $admin->id);
    $this->getJson($formUrl)->assertOk()->assertJsonPath('revision', 1);
    $this->actingAs(User::factory()->create(['email_verified_at' => now()]))->get($download)->assertOk()->assertDownload('guide.txt');
});
