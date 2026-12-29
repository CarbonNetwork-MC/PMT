<?php

use App\Livewire\Components\Board\Column;
use App\Livewire\Components\Board\Modal;
use App\Livewire\Projects\Sprints\Overview;
use App\Models\ColumnColor;
use App\Models\Log;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Str;
use Livewire\Livewire;

uses(RefreshDatabase::class);

const ATTACK = '<img src=x onerror=alert(1)><script>alert(2)</script>';

beforeEach(function () {
    // The logs table only accepts local, staging and production
    $this->app['env'] = 'local';

    $this->owner = User::create(['uuid' => (string) Str::uuid(), 'name' => 'Owner', 'email' => 'owner@example.test', 'password' => 'secret'])->fresh();
    $this->actingAs($this->owner);
    $this->project = Project::create(['uuid' => (string) Str::uuid(), 'name' => 'Alpha', 'owner_uuid' => $this->owner->uuid]);
    $color = ColumnColor::create(['name' => 'blue', 'text_color' => '500', 'background_color' => '100']);
    $this->column = $this->project->columns()->create(['name' => 'Todo', 'position' => 1, 'column_type' => 'todo', 'color_id' => $color->id]);
    $this->sprint = $this->project->sprints()->create(['uuid' => (string) Str::uuid(), 'name' => ATTACK, 'start_date' => now(), 'end_date' => now()->addWeek(), 'status' => 'active']);

    $this->dashboard = fn () => $this->get(route('projects.dashboard.render', $this->project->uuid))->assertOk();
    $this->log = fn (string $description) => Log::create(['user_uuid' => $this->owner->uuid, 'project_uuid' => $this->project->uuid, 'action' => 'create', 'table' => 'cards', 'data' => '{}', 'description' => $description, 'environment' => 'local']);
});

function assertHarmless(string $html): void {
    expect($html)->not->toContain('<img src=x')->not->toContain('<script>alert')->toContain('&lt;img src=x');
}

test('log rows that are already stored are harmless and keep their bold text', function () {
    ($this->log)('Card <b>' . ATTACK . '</b> was created.<b onclick="alert(3)">x</b>');

    $html = ($this->dashboard)()->getContent();

    assertHarmless($html);
    expect($html)->toContain('Card <b>&lt;img')->not->toContain('<b onclick');
});

test('log rows that are stored escaped are not escaped twice', function () {
    ($this->log)('Card <b>' . e('Tom & <i>Jerry</i>') . '</b> was created.');

    ($this->dashboard)()->assertSee('Card <b>Tom &amp; &lt;i&gt;Jerry&lt;/i&gt;</b> was created.', false);
});

test('a card created on the board is harmless on the dashboard', function () {
    Livewire::test(Column::class, ['column' => $this->column, 'sprint' => $this->sprint, 'users' => collect(), 'refreshKey' => 0])
        ->set('cardName', ATTACK)
        ->call('addCard');

    expect(Log::count())->toBe(1);
    assertHarmless(($this->dashboard)()->getContent());
});

test('a card description is shown as text', function () {
    $card = $this->sprint->cards()->create(['title' => 'Card', 'description' => ATTACK, 'column_id' => $this->column->id]);

    assertHarmless(Livewire::test(Modal::class, ['project' => $this->project, 'card' => $card, 'users' => collect([$this->owner])])->html());
});

test('names in confirmation messages are shown as text', function () {
    $page = Livewire::test(Overview::class, ['uuid' => $this->project->uuid]);

    foreach (['editSprint', 'deleteSprint', 'completeSprint'] as $action) {
        assertHarmless($page->call($action, $this->sprint->uuid)->html());
    }
});

test('flash messages only allow bold text', function (string $type) {
    session()->flash($type, 'Added <b>' . ATTACK . '</b>');

    $html = Blade::render('<x-alert />');
    assertHarmless($html);
    expect($html)->toContain('Added <b>&lt;img');
})->with(['success', 'error']);
