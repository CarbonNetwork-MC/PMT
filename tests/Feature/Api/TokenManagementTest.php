<?php

use App\Livewire\Projects\Settings\API;
use App\Models\Log;
use App\Models\Project;
use App\Models\ProjectRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(Database\Seeders\ProjectRoleSeeder::class);

    // The logs table only accepts local, staging and production
    $this->app['env'] = 'local';

    $user = fn (string $name) => User::create(['uuid' => (string) Str::uuid(), 'name' => $name, 'email' => "{$name}@example.test", 'password' => 'secret'])->fresh();
    $this->owner = $user('owner');
    $this->stranger = $user('stranger');
    $this->project = Project::create(['uuid' => (string) Str::uuid(), 'name' => 'Alpha', 'owner_uuid' => $this->owner->uuid]);
    $this->other = Project::create(['uuid' => (string) Str::uuid(), 'name' => 'Beta', 'owner_uuid' => $this->stranger->uuid]);
});

test('all settings pages link to the api page', function () {
    $this->actingAs($this->owner);

    foreach (['general', 'members', 'columns', 'api', 'admin'] as $page) {
        $this->get(route("projects.settings.{$page}.render", $this->project->uuid))->assertOk()
            ->assertSee(route('projects.settings.api.render', $this->project->uuid));
    }
});

test('strangers cannot open the api page', function () {
    $this->actingAs($this->stranger)
        ->get(route('projects.settings.api.render', $this->project->uuid))->assertForbidden();
});

test('an owner can create a token that works', function () {
    $this->actingAs($this->owner);

    $component = Livewire::test(API::class, ['uuid' => $this->project->uuid])
        ->set('tokenName', '<i>Agent</i>')
        ->set('expiresInDays', '30')
        ->call('generateApiToken')
        ->assertHasNoErrors()
        ->assertSee('owner');

    $token = $this->project->tokens()->sole();
    expect($token->created_by)->toBe($this->owner->uuid);
    expect($token->abilities)->toBe(['project:read']);
    expect($token->expires_at->isSameDay(now()->addDays(30)))->toBeTrue();
    expect(Log::sole()->description)->toContain('&lt;i&gt;Agent');

    $this->app['auth']->forgetGuards();
    $this->withToken($component->get('apiToken'))->get('/api/v1/project')
        ->assertOk()->assertJsonPath('data.name', 'Alpha');
});

test('a token needs a name and a known expiry', function () {
    $this->actingAs($this->owner);

    Livewire::test(API::class, ['uuid' => $this->project->uuid])
        ->set('expiresInDays', '9999')
        ->call('generateApiToken')
        ->assertHasErrors(['tokenName', 'expiresInDays']);
});

test('an owner can revoke a token, but not one of another project', function () {
    $this->actingAs($this->owner);
    $own = $this->project->createToken('own')->accessToken;
    $foreign = $this->other->createToken('foreign')->accessToken;

    $component = Livewire::test(API::class, ['uuid' => $this->project->uuid]);
    $component->call('revokeToken', $own->id)->call('confirmRevokeToken');
    expect($this->project->tokens()->count())->toBe(0);
    expect(Log::sole()->action)->toBe('delete');

    try {
        $component->call('revokeToken', $foreign->id)->call('confirmRevokeToken');
    } catch (Illuminate\Database\Eloquent\ModelNotFoundException) {
    }
    expect($this->other->tokens()->count())->toBe(1);
});

test('someone who lost access cannot create or revoke tokens from an open page', function () {
    $token = $this->project->createToken('existing')->accessToken;
    $this->actingAs($this->stranger);
    $open = fn () => Livewire::test(API::class, ['uuid' => $this->project->uuid]);

    // Removed from the project: every request is refused
    $open()->call('generateApiToken')->assertForbidden();
    $open()->call('confirmRevokeToken')->assertForbidden();

    // Still a member, but no longer an admin
    $this->project->members()->create(['user_uuid' => $this->stranger->uuid, 'project_role_id' => ProjectRole::where('slug', 'member')->value('id')]);
    $open()
        ->set('tokenName', 'Sneaky')
        ->call('generateApiToken')
        ->set('revokeTokenId', $token->id)
        ->call('confirmRevokeToken')
        ->assertOk();

    expect($this->project->tokens()->pluck('name')->all())->toBe(['existing']);
});

test('write access has to be chosen and unknown abilities are refused', function () {
    $this->actingAs($this->owner);

    Livewire::test(API::class, ['uuid' => $this->project->uuid])
        ->set('tokenName', 'Writer')
        ->set('writeAbilities', ['cards:write'])
        ->call('generateApiToken')
        ->assertHasNoErrors()
        ->assertSet('writeAbilities', [])
        ->set('tokenName', 'Admin')
        ->set('writeAbilities', ['*'])
        ->call('generateApiToken')
        ->assertHasErrors('writeAbilities.0');

    expect($this->project->tokens()->sole()->abilities)->toBe(['project:read', 'cards:write']);
});
