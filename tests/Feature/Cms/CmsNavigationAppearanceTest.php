<?php

use App\Models\Role;
use App\Models\User;
use App\Services\Cms\NavigationService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function cmsNavigationAppearanceAdmin(): User
{
    test()->seed(PermissionSeeder::class);
    test()->seed(RoleSeeder::class);
    $user = User::factory()->create(['email_verified_at'=>now()]);
    $user->roles()->attach(Role::where('name','admin')->firstOrFail()->id);
    return $user;
}

function cmsNavigationAppearanceItem(array $overrides = []): array
{
    return array_replace(['id'=>(string) Str::uuid(), 'parent'=>null, 'label'=>'Home', 'kind'=>'builtin', 'target'=>'home', 'feature'=>null, 'audience'=>'all', 'permission'=>null, 'device'=>'all', 'new_tab'=>false], $overrides);
}

it('keeps navigation appearance and icons private until the saved draft is published', function () {
    $admin = cmsNavigationAppearanceAdmin();
    $service = app(NavigationService::class);
    $item = cmsNavigationAppearanceItem(['icon'=>'home']);
    $appearance = ['desktop'=>['text_color'=>'#123456','font_size'=>16], 'mobile'=>['gap'=>8]];
    $url = route('admin.navigation.update');
    $this->actingAs($admin)->put($url,['revision'=>0,'action'=>'save','items'=>[$item],'appearance'=>$appearance])->assertRedirect()->assertSessionHasNoErrors();
    expect($service->publicMenu(null))->toBeNull()->and($service->publicAppearance())->toBe([]);
    // Publication uses the saved snapshot, not replacement content in the request.
    $this->put($url,['revision'=>1,'action'=>'publish','items'=>[],'appearance'=>['desktop'=>['text_color'=>'#ffffff']]])->assertRedirect()->assertSessionHasNoErrors();
    expect($service->publicMenu(null)[0]['icon'])->toBe('home')->and($service->publicAppearance())->toBe($appearance);
    $item['icon']='star';
    $this->put($url,['revision'=>2,'action'=>'save','items'=>[$item],'appearance'=>['desktop'=>['text_color'=>'#abcdef']]])->assertRedirect()->assertSessionHasNoErrors();
    expect($service->publicMenu(null)[0]['icon'])->toBe('home')->and($service->publicAppearance())->toBe($appearance);
    $this->put($url,['revision'=>3,'action'=>'publish','items'=>[$item]])->assertRedirect()->assertSessionHasNoErrors();
    expect($service->publicMenu(null)[0]['icon'])->toBe('star')->and($service->publicAppearance()['desktop']['text_color'])->toBe('#abcdef');
});

it('rejects invalid style values and unregistered icons without modifying the revision', function () {
    $admin = cmsNavigationAppearanceAdmin();
    $url = route('admin.navigation.update');
    $item = cmsNavigationAppearanceItem(['icon'=>'arbitrary-component']);
    $this->actingAs($admin)->put($url,['revision'=>0,'action'=>'save','items'=>[$item]])->assertSessionHasErrors('items.0.icon');
    $item['icon']='home';
    $this->put($url,['revision'=>0,'action'=>'save','items'=>[$item],'appearance'=>['desktop'=>['text_color'=>'url(https://example.com)','font_size'=>100]]])->assertSessionHasErrors(['appearance.desktop.text_color','appearance.desktop.font_size']);
    $this->put($url,['revision'=>0,'action'=>'save','items'=>[$item],'appearance'=>['desktop'=>['unexpected'=>'value']]])->assertSessionHasErrors('appearance.desktop');
    $this->assertDatabaseHas('cms_navigation',['id'=>1,'revision'=>0]);
});

it('restores legacy navigation without losing custom saved appearance and rejects stale edits', function () {
    $admin = cmsNavigationAppearanceAdmin();
    $service = app(NavigationService::class);
    $item = cmsNavigationAppearanceItem();
    $appearance = ['desktop'=>['radius'=>0,'font_weight'=>'600']];
    $url = route('admin.navigation.update');
    $this->actingAs($admin)->put($url,['revision'=>0,'action'=>'save','items'=>[$item],'appearance'=>$appearance])->assertSessionHasNoErrors();
    $this->put($url,['revision'=>1,'action'=>'publish','items'=>[$item]])->assertSessionHasNoErrors();
    $this->put($url,['revision'=>1,'action'=>'save','items'=>[]])->assertSessionHasErrors('revision');
    $this->put($url,['revision'=>2,'action'=>'legacy','items'=>[]])->assertSessionHasNoErrors();
    expect($service->publicAppearance())->toBe([])->and($service->publicMenu(null))->toBeNull();
    expect(json_decode(DB::table('cms_navigation')->find(1)->draft_appearance,true))->toBe($appearance);
    $this->put($url,['revision'=>3,'action'=>'publish','items'=>[]])->assertSessionHasNoErrors();
    expect($service->publicAppearance())->toBe($appearance)->and($service->publicMenu(null)[0]['icon'])->toBeNull();
});

it('prevents unauthorized navigation appearance changes', function () {
    $user = User::factory()->create(['email_verified_at'=>now()]);
    $this->actingAs($user)->put(route('admin.navigation.update'),['revision'=>0,'action'=>'save','items'=>[],'appearance'=>['desktop'=>['gap'=>0]]])->assertForbidden();
    $this->assertDatabaseHas('cms_navigation',['id'=>1,'revision'=>0]);
});
