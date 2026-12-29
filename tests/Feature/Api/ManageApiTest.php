<?php

use App\Models\Card;
use App\Models\Log;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function manageProject(string $name): object {
    $owner = User::create(['uuid' => (string) Str::uuid(), 'name' => "{$name} owner", 'email' => Str::slug($name) . '@example.test', 'password' => 'secret']);
    $project = Project::create(['uuid' => (string) Str::uuid(), 'name' => $name, 'owner_uuid' => $owner->uuid]);
    $todo = $project->columns()->create(['name' => 'Todo', 'position' => 1, 'column_type' => 'todo']);
    $done = $project->columns()->create(['name' => 'Done', 'position' => 2, 'column_type' => 'done']);
    $sprint = fn (string $status, bool $archived = false) => $project->sprints()->create(['uuid' => (string) Str::uuid(), 'name' => $status, 'start_date' => '2027-01-04', 'end_date' => '2027-01-15', 'status' => $status, 'is_archived' => $archived]);
    $planned = $sprint('planned');
    $active = $sprint('active');
    $completed = $sprint('completed');
    $archived = $sprint('completed', true);
    $card = $active->cards()->create(['title' => 'Open', 'column_id' => $todo->id]);
    $task = $card->tasks()->create(['description' => 'Task']);
    $doneCard = $active->cards()->create(['title' => 'Finished', 'column_id' => $done->id]);
    $oldCard = $archived->cards()->create(['title' => 'Old', 'column_id' => $todo->id]);
    $oldTask = $oldCard->tasks()->create(['description' => 'Old task']);
    $backlog = $project->backlogs()->create(['uuid' => (string) Str::uuid(), 'name' => 'Ideas']);

    return (object) compact('owner', 'project', 'todo', 'done', 'planned', 'active', 'completed', 'archived', 'card', 'task', 'doneCard', 'oldCard', 'oldTask', 'backlog');
}

const MANAGE_ABILITIES = ['sprints:manage', 'cards:approve', 'cards:delete'];

beforeEach(function () {
    // The logs table only accepts local, staging and production
    $this->app['env'] = 'local';

    $this->a = manageProject('Alpha');
    $this->b = manageProject('Beta');

    $this->useToken = function (array $abilities) {
        $token = $this->a->project->createToken('agent', ['project:read', ...$abilities]);
        $token->accessToken->forceFill(['created_by' => $this->a->owner->uuid])->save();
        $this->app['auth']->forgetGuards();
        $this->withToken($token->plainTextToken);
    };
    ($this->useToken)(MANAGE_ABILITIES);

    $this->requests = fn (object $p) => [
        'sprints:manage' => [
            ['PATCH', "sprints/{$p->planned->uuid}", ['name' => 'New']],
            ['POST', "sprints/{$p->planned->uuid}/start", []],
            ['POST', "sprints/{$p->active->uuid}/complete", ['backlog_uuid' => $this->a->backlog->uuid]],
            ['POST', "sprints/{$p->completed->uuid}/archive", []],
        ],
        'cards:approve' => [['PATCH', "cards/{$p->card->id}/approval", ['approval_status' => 'Approved']]],
        'cards:delete' => [
            ['DELETE', "tasks/{$p->task->id}", []],
            ['DELETE', "cards/{$p->card->id}", []],
        ],
    ];
});

test('every management route needs its own ability', function (string $ability) {
    ($this->useToken)(['cards:write', 'backlog:write', ...array_diff(MANAGE_ABILITIES, [$ability])]);

    foreach (($this->requests)($this->a)[$ability] as [$method, $path, $body]) {
        $this->json($method, "/api/v1/{$path}", $body)->assertForbidden();
    }
    if ($ability === 'sprints:manage') $this->postJson('/api/v1/sprints', [])->assertForbidden();
    expect(Log::count())->toBe(0);
})->with(MANAGE_ABILITIES);

test('records of another project cannot be managed', function () {
    foreach (array_merge(...array_values(($this->requests)($this->b))) as [$method, $path, $body]) {
        $this->json($method, "/api/v1/{$path}", $body)->assertNotFound();
    }
    expect(Card::find($this->b->card->id))->not->toBeNull();
    expect(Log::count())->toBe(0);
});

test('a sprint can be created and updated', function () {
    $uuid = $this->postJson('/api/v1/sprints', ['name' => 'Sprint 1', 'start_date' => '2027-02-01', 'end_date' => '2027-02-14'])
        ->assertCreated()
        ->assertJsonPath('data.status', 'planned')
        ->assertJsonPath('data.is_archived', false)
        ->assertJsonPath('data.cards_count', 0)
        ->assertJsonPath('data.start_date', '2027-02-01')
        ->json('data.uuid');

    $this->patchJson("/api/v1/sprints/{$uuid}", ['end_date' => '2027-02-21'])->assertOk()->assertJsonPath('data.name', 'Sprint 1')->assertJsonPath('data.end_date', '2027-02-21');
    // Compared with the saved start date
    $this->patchJson("/api/v1/sprints/{$uuid}", ['end_date' => '2027-01-01'])->assertJsonValidationErrors('end_date');
    $this->patchJson("/api/v1/sprints/{$uuid}", ['start_date' => '2027-03-01'])->assertJsonValidationErrors('end_date');
    // The status only changes through start, complete and archive
    $this->patchJson("/api/v1/sprints/{$uuid}", ['status' => 'completed'])->assertJsonValidationErrors('status');
    $this->postJson('/api/v1/sprints', ['name' => 'X', 'start_date' => '2027-02-01T10:00:00Z', 'end_date' => '2027-02-02'])->assertJsonValidationErrors('start_date');
    $this->postJson('/api/v1/sprints', ['name' => 'X'])->assertJsonValidationErrors(['start_date', 'end_date']);

    expect(Log::pluck('action')->all())->toBe(['create', 'update']);
    expect(Log::first()->user_uuid)->toBe($this->a->owner->uuid);
});

test('a sprint goes from planned to active to completed to archived', function () {
    $url = "/api/v1/sprints/{$this->a->planned->uuid}";

    $this->postJson("{$url}/complete")->assertConflict();
    $this->postJson("{$url}/archive")->assertConflict();
    $this->postJson("{$url}/start")->assertOk()->assertJsonPath('data.status', 'active');
    $this->postJson("{$url}/start")->assertConflict();
    $this->postJson("{$url}/archive")->assertConflict();
    $this->postJson("{$url}/complete")->assertOk()->assertJsonPath('data.status', 'completed');
    $this->postJson("{$url}/archive")->assertOk()->assertJsonPath('data.is_archived', true);
    expect($this->a->planned->fresh()->archived_by)->toBe($this->a->owner->uuid);

    foreach (['start', 'complete', 'archive'] as $action) $this->postJson("{$url}/{$action}")->assertConflict();
    $this->patchJson($url, ['name' => 'X'])->assertConflict();
});

test('completing a sprint needs a valid target for incomplete cards', function () {
    $url = "/api/v1/sprints/{$this->a->active->uuid}/complete";

    $this->postJson($url)->assertJsonValidationErrors('backlog_uuid');
    foreach ([$this->a->active, $this->a->completed, $this->a->archived, $this->b->planned] as $sprint) {
        $this->postJson($url, ['sprint_uuid' => $sprint->uuid])->assertJsonValidationErrors('sprint_uuid');
    }
    $this->postJson($url, ['backlog_uuid' => $this->b->backlog->uuid])->assertJsonValidationErrors('backlog_uuid');
    $this->postJson($url, ['backlog_uuid' => $this->a->backlog->uuid, 'sprint_uuid' => $this->a->planned->uuid])->assertUnprocessable();

    expect($this->a->active->fresh()->status)->toBe('active');
    expect($this->a->active->cards()->count())->toBe(2);
});

test('incomplete cards move to the backlog or sprint, finished cards stay', function (string $target) {
    $body = $target === 'backlog' ? ['backlog_uuid' => $this->a->backlog->uuid] : ['sprint_uuid' => $this->a->planned->uuid];

    $this->postJson("/api/v1/sprints/{$this->a->active->uuid}/complete", $body)->assertOk()
        ->assertJsonPath('data.status', 'completed')->assertJsonPath('data.cards_count', 1);

    expect($this->a->active->cards()->pluck('title')->all())->toBe(['Finished']);
    $moved = ($target === 'backlog' ? $this->a->backlog : $this->a->planned)->cards()->sole();
    expect($moved->title)->toBe('Open');
    expect($moved->tasks()->count())->toBe(1);
})->with(['backlog', 'sprint']);

test('a card can be approved and this is logged once', function () {
    $url = "/api/v1/cards/{$this->a->card->id}/approval";

    $this->patchJson($url, ['approval_status' => 'Needs Work'])->assertOk()->assertJsonPath('data.approval_status', 'Needs Work');
    $this->patchJson($url, ['approval_status' => 'Needs Work'])->assertOk();
    $this->patchJson($url, ['approval_status' => 'Fine'])->assertJsonValidationErrors('approval_status');

    expect(Log::sole()->description)->toContain('<b>None</b> to <b>Needs Work</b>');
});

test('cards and tasks can be deleted and stay readable in the log', function () {
    $extra = $this->a->card->tasks()->create(['description' => 'Extra']);
    $this->deleteJson("/api/v1/tasks/{$extra->id}")->assertNoContent();
    expect(Task::find($extra->id))->toBeNull();

    $this->deleteJson("/api/v1/cards/{$this->a->card->id}")->assertNoContent();
    expect(Card::find($this->a->card->id))->toBeNull();
    expect(Task::find($this->a->task->id))->toBeNull();

    $data = json_decode(Log::where('table', 'cards')->sole()->data, true);
    expect($data['title'])->toBe('Open');
    expect($data['tasks'][0]['description'])->toBe('Task');
    expect($data)->not->toHaveKey('sprint');
    expect(Log::pluck('description')->implode(' '))->not->toMatch('/<b>:/');

    $this->deleteJson("/api/v1/cards/{$this->a->card->id}")->assertNotFound();
});

test('archived cards cannot be approved or deleted', function () {
    $this->patchJson("/api/v1/cards/{$this->a->oldCard->id}/approval", ['approval_status' => 'Approved'])->assertConflict();
    $this->deleteJson("/api/v1/cards/{$this->a->oldCard->id}")->assertConflict();
    $this->deleteJson("/api/v1/tasks/{$this->a->oldTask->id}")->assertConflict();
});
