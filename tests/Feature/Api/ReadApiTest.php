<?php

use App\Models\Backlog;
use App\Models\Card;
use App\Models\Log;
use App\Models\Project;
use App\Models\ProjectRole;
use App\Models\Sprint;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function apiProject(string $name): array {
    $owner = User::create(['uuid' => (string) Str::uuid(), 'name' => "{$name} owner", 'email' => Str::slug($name) . '@example.test', 'password' => 'secret']);
    $project = Project::create(['uuid' => (string) Str::uuid(), 'name' => $name, 'owner_uuid' => $owner->uuid]);
    $todo = $project->columns()->create(['name' => 'Todo', 'position' => 1, 'column_type' => 'todo']);
    $done = $project->columns()->create(['name' => 'Done', 'position' => 2, 'column_type' => 'done']);

    $sprint = $project->sprints()->create(['uuid' => (string) Str::uuid(), 'name' => 'Active', 'start_date' => now(), 'end_date' => now()->addWeek(), 'status' => 'active']);
    $card = $sprint->cards()->create(['title' => "{$name} card", 'column_id' => $todo->id]);
    $card->assignees()->create(['user_uuid' => $owner->uuid]);
    $card->tasks()->create(['description' => 'One', 'status' => 'done', 'estimated_time' => 5]);
    $card->tasks()->create(['description' => 'Two', 'status' => 'todo', 'task_index' => 1])
        ->assignees()->create(['user_uuid' => $owner->uuid]);

    $backlog = $project->backlogs()->create(['uuid' => (string) Str::uuid(), 'name' => 'Ideas']);
    $backlogCard = $backlog->cards()->create(['title' => "{$name} idea"]);
    $backlogCard->tasks()->create(['description' => 'Think']);

    $token = $project->createToken('test', ['project:read'])->plainTextToken;

    return compact('owner', 'project', 'todo', 'done', 'sprint', 'card', 'backlog', 'backlogCard', 'token');
}

beforeEach(function () {
    $this->a = apiProject('Alpha');
    $this->b = apiProject('Beta');
    $this->withToken($this->a['token']);
});

test('requests without a valid token get a json 401', function (?string $token) {
    $this->flushHeaders();
    if ($token) $this->withToken($token);

    $this->get('/api/v1/project')->assertUnauthorized()->assertJsonStructure(['message']);
})->with([null, '1|wrong']);

test('expired tokens and tokens without the read ability are refused', function () {
    $this->withToken($this->a['project']->createToken('old', ['project:read'], now()->subMinute())->plainTextToken)
        ->get('/api/v1/project')->assertUnauthorized();

    $this->app['auth']->forgetGuards();

    $this->withToken($this->a['project']->createToken('none', [])->plainTextToken)
        ->get('/api/v1/project')->assertForbidden();
});

test('context describes the project and never contains email addresses', function () {
    $member = User::create(['uuid' => (string) Str::uuid(), 'name' => 'Member', 'email' => 'member@example.test', 'password' => 'secret']);
    $role = ProjectRole::create(['name' => 'Member', 'slug' => 'member']);
    $this->a['project']->members()->create(['user_uuid' => $member->uuid, 'project_role_id' => $role->id]);

    $response = $this->get('/api/v1/context')->assertOk()
        ->assertJsonPath('data.project.owner.name', 'Alpha owner')
        ->assertJsonPath('data.members.0', ['uuid' => $member->uuid, 'name' => 'Member', 'role' => 'member'])
        ->assertJsonPath('data.columns.*.name', ['Todo', 'Done'])
        ->assertJsonPath('data.active_sprints.0.cards_count', 1)
        ->assertJsonPath('data.backlogs.0.cards_count', 1)
        ->assertJsonPath('data.token_abilities', ['project:read']);

    expect($response->getContent())->not->toContain('@example.test');
    expect($this->get('/api/v1/project')->assertOk()->getContent())->not->toContain('@example.test');
});

test('sprints can be filtered on status and archive', function () {
    $this->a['project']->sprints()->create(['uuid' => (string) Str::uuid(), 'name' => 'Old', 'start_date' => now(), 'end_date' => now(), 'status' => 'completed', 'is_archived' => true]);

    $this->get('/api/v1/sprints')->assertJsonPath('data.*.name', ['Active']);
    $this->get('/api/v1/sprints?status=planned')->assertJsonCount(0, 'data');
    $this->get('/api/v1/sprints?archived=true')->assertJsonPath('data.*.name', ['Old']);
    $this->get('/api/v1/sprints?status=nope')->assertUnprocessable()->assertJsonValidationErrors('status');
});

test('the board only shows cards of the requested sprint', function () {
    $other = $this->a['project']->sprints()->create(['uuid' => (string) Str::uuid(), 'name' => 'Next', 'start_date' => now(), 'end_date' => now()]);
    $other->cards()->create(['title' => 'Later', 'column_id' => $this->a['todo']->id]);

    $this->get("/api/v1/sprints/{$this->a['sprint']->uuid}/board")->assertOk()
        ->assertJsonPath('data.columns.0.cards.*.title', ['Alpha card'])
        ->assertJsonPath('data.columns.0.cards.0.tasks_count', 2)
        ->assertJsonPath('data.columns.0.cards.0.tasks_done_count', 1)
        ->assertJsonPath('data.columns.1.cards', []);
});

test('cards can be filtered, searched and paginated', function () {
    $second = $this->a['sprint']->cards()->create(['title' => 'Login fix', 'description' => 'Broken form', 'column_id' => $this->a['done']->id]);
    $archived = $this->a['project']->sprints()->create(['uuid' => (string) Str::uuid(), 'name' => 'Old', 'start_date' => now(), 'end_date' => now(), 'is_archived' => true]);
    $archived->cards()->create(['title' => 'Archived', 'column_id' => $this->a['done']->id]);

    $titles = fn (string $query) => $this->get("/api/v1/cards?{$query}")->assertOk()->json('data.*.title');

    expect($titles(''))->toBe(['Alpha card', 'Login fix']);
    expect($titles("sprint={$archived->uuid}"))->toBe(['Archived']);
    expect($titles('column_type=done'))->toBe(['Login fix']);
    expect($titles("assignee={$this->a['owner']->uuid}"))->toBe(['Alpha card']);
    expect($titles('q=broken'))->toBe(['Login fix']);

    $this->get('/api/v1/cards?per_page=1&page=2')
        ->assertJsonPath('data.0.id', $second->id)
        ->assertJsonPath('meta.total', 2);
    $this->get('/api/v1/cards?per_page=1000')->assertUnprocessable();
});

test('a card and a backlog card contain their tasks', function () {
    $this->get("/api/v1/cards/{$this->a['card']->id}")->assertOk()
        ->assertJsonPath('data.column.name', 'Todo')
        ->assertJsonPath('data.assignees.0.name', 'Alpha owner')
        ->assertJsonPath('data.tasks.*.description', ['One', 'Two'])
        ->assertJsonPath('data.tasks.0.estimated_time', 5)
        ->assertJsonPath('data.tasks.1.assignees.0.name', 'Alpha owner');

    $this->get("/api/v1/backlog-cards/{$this->a['backlogCard']->id}")->assertOk()
        ->assertJsonPath('data.tasks.0.description', 'Think')
        ->assertJsonMissingPath('data.tasks.0.estimated_time');

    $this->get('/api/v1/backlogs')->assertJsonPath('data.*.name', ['Ideas']);
    $this->get("/api/v1/backlogs/{$this->a['backlog']->uuid}/cards")->assertJsonPath('data.*.title', ['Alpha idea']);
});

test('nothing of another project can be reached', function () {
    foreach ([
        "sprints/{$this->b['sprint']->uuid}/board",
        "cards/{$this->b['card']->id}",
        "backlogs/{$this->b['backlog']->uuid}/cards",
        "backlog-cards/{$this->b['backlogCard']->id}",
    ] as $path) {
        $this->get("/api/v1/{$path}")->assertNotFound()->assertExactJson(['message' => 'Resource not found.']);
    }

    $this->get("/api/v1/cards?sprint={$this->b['sprint']->uuid}")->assertOk()->assertJsonCount(0, 'data');
});

test('activity is limited to the project and can be read from a moment in time', function () {
    foreach ([[$this->a, 'Old', now()->subDay()], [$this->a, 'New &amp; <b>bold</b>', now()], [$this->b, 'Other', now()]] as [$owner, $text, $at]) {
        $log = new Log(['user_uuid' => $owner['owner']->uuid, 'project_uuid' => $owner['project']->uuid, 'action' => 'update', 'table' => 'cards', 'data' => '{"title":"x"}', 'description' => $text, 'environment' => 'local']);
        $log->created_at = $at;
        $log->save();
    }

    $this->get('/api/v1/activity')->assertOk()
        ->assertJsonPath('data.*.description', ['New & bold', 'Old'])
        ->assertJsonPath('data.0.data.title', 'x');

    // The same moment written in another timezone
    $since = urlencode(now()->subHour()->setTimezone('+05:00')->toIso8601String());
    $this->get("/api/v1/activity?since={$since}")->assertJsonPath('data.*.description', ['New & bold']);
    $this->get('/api/v1/activity?since=nonsense')->assertUnprocessable();
});

test('each token has its own rate limit', function () {
    for ($i = 0; $i < 120; $i++) $this->get('/api/v1/project')->assertOk();
    $this->get('/api/v1/project')->assertTooManyRequests()->assertHeader('Retry-After');

    $this->app['auth']->forgetGuards();
    $this->withToken($this->b['token'])->get('/api/v1/project')->assertOk();
});
