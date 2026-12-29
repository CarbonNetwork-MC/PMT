<?php

use App\Models\BacklogCard;
use App\Models\Card;
use App\Models\Log;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function writeProject(string $name): object {
    $owner = User::create(['uuid' => (string) Str::uuid(), 'name' => "{$name} owner", 'email' => Str::slug($name) . '@example.test', 'password' => 'secret']);
    $project = Project::create(['uuid' => (string) Str::uuid(), 'name' => $name, 'owner_uuid' => $owner->uuid]);
    $todo = $project->columns()->create(['name' => 'Todo', 'position' => 1, 'column_type' => 'todo']);
    $done = $project->columns()->create(['name' => 'Done', 'position' => 2, 'column_type' => 'done']);
    $sprint = fn (string $title, bool $archived = false) => $project->sprints()->create(['uuid' => (string) Str::uuid(), 'name' => $title, 'start_date' => now(), 'end_date' => now()->addWeek(), 'status' => 'active', 'is_archived' => $archived]);
    $current = $sprint('Current');
    $next = $sprint('Next');
    $archived = $sprint('Archived', true);
    $card = $current->cards()->create(['title' => 'Card', 'column_id' => $todo->id]);
    $task = $card->tasks()->create(['description' => 'Task', 'estimated_time' => 5]);
    $task->assignees()->create(['user_uuid' => $owner->uuid]);
    $oldCard = $archived->cards()->create(['title' => 'Old', 'column_id' => $todo->id]);
    $oldTask = $oldCard->tasks()->create(['description' => 'Old task']);
    $backlog = $project->backlogs()->create(['uuid' => (string) Str::uuid(), 'name' => 'Ideas']);
    $bugs = $project->backlogs()->create(['uuid' => (string) Str::uuid(), 'name' => 'Bugs']);
    $idea = $backlog->cards()->create(['title' => 'Idea']);
    $idea->tasks()->create(['description' => 'Think'])->assignees()->create(['user_uuid' => $owner->uuid]);

    return (object) compact('owner', 'project', 'todo', 'done', 'current', 'next', 'archived', 'card', 'task', 'oldCard', 'oldTask', 'backlog', 'bugs', 'idea');
}

beforeEach(function () {
    // The logs table only accepts local, staging and production
    $this->app['env'] = 'local';

    $this->a = writeProject('Alpha');
    $this->b = writeProject('Beta');

    $this->useToken = function (array $abilities, bool $creator = true) {
        $token = $this->a->project->createToken('agent', ['project:read', ...$abilities]);
        if ($creator) $token->accessToken->forceFill(['created_by' => $this->a->owner->uuid])->save();
        $this->app['auth']->forgetGuards();
        $this->withToken($token->plainTextToken);

        return $token->accessToken;
    };
    $this->token = ($this->useToken)(['cards:write', 'backlog:write']);

    $this->writes = fn (object $p) => [
        'cards:write' => [
            ['POST', "sprints/{$p->current->uuid}/cards", ['title' => 'New']],
            ['PATCH', "cards/{$p->card->id}", ['title' => 'New']],
            ['POST', "cards/{$p->card->id}/move", ['column_id' => $this->a->done->id]],
            ['POST', "cards/{$p->card->id}/tasks", ['tasks' => [['description' => 'New']]]],
            ['PUT', "cards/{$p->card->id}/assignees", ['user_uuids' => []]],
            ['PATCH', "tasks/{$p->task->id}", ['status' => 'done']],
            ['PUT', "tasks/{$p->task->id}/assignees", ['user_uuids' => []]],
        ],
        'backlog:write' => [
            ['POST', "backlogs/{$p->backlog->uuid}/cards", ['title' => 'New']],
            ['PATCH', "backlog-cards/{$p->idea->id}", ['title' => 'New']],
            ['POST', "backlog-cards/{$p->idea->id}/move", ['backlog_uuid' => $this->a->bugs->uuid]],
        ],
    ];
});

test('every write route needs its own ability', function (array $abilities, string $refused, bool $creator) {
    ($this->useToken)($abilities, $creator);

    foreach (($this->writes)($this->a)[$refused] as [$method, $path, $body]) {
        $this->json($method, "/api/v1/{$path}", $body)->assertForbidden();
    }
    expect(Log::count())->toBe(0);
})->with([
    'read only, cards' => [[], 'cards:write', true],
    'read only, backlog' => [[], 'backlog:write', true],
    'backlog token on cards' => [['backlog:write'], 'cards:write', true],
    'card token on backlog' => [['cards:write'], 'backlog:write', true],
    'token without creator' => [['cards:write'], 'cards:write', false],
]);

test('records of another project cannot be changed', function () {
    foreach (array_merge(...array_values(($this->writes)($this->b))) as [$method, $path, $body]) {
        $this->json($method, "/api/v1/{$path}", $body)->assertNotFound();
    }
    expect(Log::count())->toBe(0);
});

test('ids of another project are refused in the body', function () {
    $b = $this->b;
    foreach ([
        ['POST', "sprints/{$this->a->current->uuid}/cards", ['title' => 'X', 'column_id' => $b->todo->id], 'column_id'],
        ['POST', "cards/{$this->a->card->id}/move", ['column_id' => $b->todo->id], 'column_id'],
        ['POST', "cards/{$this->a->card->id}/move", ['sprint_uuid' => $b->next->uuid], 'sprint_uuid'],
        ['POST', "cards/{$this->a->card->id}/move", ['backlog_uuid' => $b->backlog->uuid], 'backlog_uuid'],
        ['POST', "backlog-cards/{$this->a->idea->id}/move", ['sprint_uuid' => $b->next->uuid], 'sprint_uuid'],
        ['POST', "backlog-cards/{$this->a->idea->id}/move", ['backlog_uuid' => $b->bugs->uuid], 'backlog_uuid'],
        ['PUT', "cards/{$this->a->card->id}/assignees", ['user_uuids' => [$b->owner->uuid]], 'user_uuids.0'],
        ['PUT', "tasks/{$this->a->task->id}/assignees", ['user_uuids' => [$b->owner->uuid]], 'user_uuids.0'],
    ] as [$method, $path, $body, $field]) {
        $this->json($method, "/api/v1/{$path}", $body)->assertUnprocessable()->assertJsonValidationErrors($field);
    }
});

test('archived sprints cannot be changed', function () {
    $a = $this->a;
    foreach ([
        ['POST', "sprints/{$a->archived->uuid}/cards", ['title' => 'X']],
        ['PATCH', "cards/{$a->oldCard->id}", ['title' => 'X']],
        ['POST', "cards/{$a->oldCard->id}/move", ['sprint_uuid' => $a->current->uuid]],
        ['POST', "cards/{$a->card->id}/move", ['sprint_uuid' => $a->archived->uuid]],
        ['PATCH', "tasks/{$a->oldTask->id}", ['status' => 'done']],
        ['POST', "backlog-cards/{$a->idea->id}/move", ['sprint_uuid' => $a->archived->uuid]],
    ] as [$method, $path, $body]) {
        $this->json($method, "/api/v1/{$path}", $body)->assertConflict();
    }
});

test('a card can be created with tasks and is logged under the token', function () {
    $this->postJson("/api/v1/sprints/{$this->a->current->uuid}/cards", [
        'title' => '<script>alert(1)</script>',
        'deadline' => '2027-01-10T12:00:00+02:00',
        'tasks' => [['description' => 'One'], ['description' => 'Two', 'status' => 'done', 'estimated_time' => 30], ['description' => 'Three']],
    ])->assertCreated()
        ->assertJsonPath('data.column.name', 'Todo')
        ->assertJsonPath('data.card_index', 1)
        ->assertJsonPath('data.deadline', '2027-01-10T10:00:00.000000Z')
        ->assertJsonPath('data.approval_status', 'None')
        ->assertJsonCount(3, 'data.tasks');

    expect(Task::where('description', 'Three')->value('task_index'))->toBe(1);

    $log = Log::where('table', 'cards')->sole();
    expect($log->user_uuid)->toBe($this->a->owner->uuid);
    expect($log->token_id)->toBe($this->token->id);
    expect($log->description)->not->toContain('<script>');
    expect(Log::where('table', 'tasks')->count())->toBe(3);
});

test('a refused card leaves nothing behind', function () {
    $this->postJson("/api/v1/sprints/{$this->a->current->uuid}/cards", ['title' => 'X', 'tasks' => [['description' => 'ok'], ['status' => 'done']]])
        ->assertJsonValidationErrors('tasks.1.description');

    expect(Card::where('title', 'X')->exists())->toBeFalse();
});

test('fields that are not supported are refused instead of ignored', function () {
    $this->patchJson("/api/v1/cards/{$this->a->card->id}", ['title' => 'X', 'approval_status' => 'Approved'])
        ->assertJsonValidationErrors('approval_status');
    $this->postJson("/api/v1/sprints/{$this->a->current->uuid}/cards", ['title' => 'X', 'tasks' => [['description' => 'A', 'actual_time' => 1]]])
        ->assertJsonValidationErrors('tasks.0');

    expect($this->a->card->fresh())->title->toBe('Card')->approval_status->toBe('None');
});

test('updating a card only changes and logs the given fields', function () {
    $url = "/api/v1/cards/{$this->a->card->id}";

    $this->patchJson($url, ['description' => 'Text', 'deadline' => '2027-01-10'])->assertOk()
        ->assertJsonPath('data.title', 'Card')->assertJsonPath('data.description', 'Text');
    expect(Log::count())->toBe(2);

    $this->patchJson($url, ['deadline' => null, 'description' => 'Text'])->assertOk()->assertJsonPath('data.deadline', null);
    expect(Log::count())->toBe(3);
});

test('a card can be moved to a column, sprint and backlog', function () {
    $first = $this->a->current->cards()->create(['title' => 'First', 'column_id' => $this->a->done->id]);
    $url = "/api/v1/cards/{$this->a->card->id}/move";

    $this->postJson($url, ['column_id' => $this->a->done->id])->assertOk()->assertJsonPath('data.card_index', 1);
    $this->postJson($url, ['column_id' => $this->a->done->id, 'position' => 'top'])->assertOk()->assertJsonPath('data.card_index', 0);
    expect($first->fresh()->card_index)->toBe(1);

    $this->postJson($url, ['sprint_uuid' => $this->a->next->uuid])->assertOk()
        ->assertJsonPath('data.sprint_uuid', $this->a->next->uuid)->assertJsonPath('data.column_id', $this->a->done->id);

    $this->postJson($url, [])->assertUnprocessable();
    $this->postJson($url, ['backlog_uuid' => $this->a->backlog->uuid, 'column_id' => $this->a->done->id])->assertUnprocessable();

    $this->postJson($url, ['backlog_uuid' => $this->a->backlog->uuid])->assertCreated()
        ->assertJsonPath('data.tasks_count', 1)
        ->assertJsonPath('data.backlog_uuid', $this->a->backlog->uuid)
        ->assertJsonPath('data.card_index', 1)
        ->assertJsonPath('data.tasks.0.assignees.0.name', 'Alpha owner');
    expect(Card::find($this->a->card->id))->toBeNull();
});

test('moving between a sprint and a backlog needs both abilities', function () {
    ($this->useToken)(['cards:write']);
    $this->postJson("/api/v1/cards/{$this->a->card->id}/move", ['backlog_uuid' => $this->a->backlog->uuid])->assertForbidden();

    ($this->useToken)(['backlog:write']);
    $this->postJson("/api/v1/backlog-cards/{$this->a->idea->id}/move", ['sprint_uuid' => $this->a->next->uuid])->assertForbidden();

    expect(Card::find($this->a->card->id))->not->toBeNull();
    expect(BacklogCard::find($this->a->idea->id))->not->toBeNull();
});

test('tasks can be added and updated', function () {
    $this->postJson("/api/v1/cards/{$this->a->card->id}/tasks", ['tasks' => [['description' => 'Done one', 'status' => 'done']]])
        ->assertCreated()->assertJsonPath('data.tasks_count', 2);
    $this->postJson("/api/v1/cards/{$this->a->card->id}/tasks", [])->assertJsonValidationErrors('tasks');

    $this->patchJson("/api/v1/tasks/{$this->a->task->id}", ['status' => 'done', 'actual_time' => 45, 'estimated_time' => null, 'description' => 'Renamed', 'deadline' => '2027-01-10'])
        ->assertOk()
        ->assertJsonPath('data.status', 'done')
        ->assertJsonPath('data.task_index', 1)
        ->assertJsonPath('data.actual_time', 45)
        ->assertJsonPath('data.estimated_time', null);

    // Every changed field has a readable log line
    $lines = Log::where('table', 'tasks')->where('action', 'update')->pluck('description');
    expect($lines)->toHaveCount(5);
    expect($lines->implode(' '))->not->toContain('logs.board')->not->toMatch('/<b>:/');

    $this->patchJson("/api/v1/tasks/{$this->a->task->id}", ['status' => 'finished'])->assertJsonValidationErrors('status');
});

test('setting assignees replaces the list and is safe to repeat', function () {
    $owner = $this->a->owner->uuid;

    foreach (["cards/{$this->a->card->id}" => 1, "tasks/{$this->a->task->id}" => 0] as $path => $newLogs) {
        Log::query()->delete();
        $this->putJson("/api/v1/{$path}/assignees", ['user_uuids' => [$owner]])->assertOk()->assertJsonPath('data.assignees.*.uuid', [$owner]);
        $this->putJson("/api/v1/{$path}/assignees", ['user_uuids' => [$owner]])->assertOk()->assertJsonCount(1, 'data.assignees');
        expect(Log::count())->toBe($newLogs);

        $this->putJson("/api/v1/{$path}/assignees", ['user_uuids' => []])->assertOk()->assertJsonCount(0, 'data.assignees');
        $this->putJson("/api/v1/{$path}/assignees", [])->assertJsonValidationErrors('user_uuids');
    }
});

test('backlog cards can be created, updated and moved', function () {
    $id = $this->postJson("/api/v1/backlogs/{$this->a->backlog->uuid}/cards", ['title' => 'Bug', 'tasks' => [['description' => 'Fix']]])
        ->assertCreated()->assertJsonPath('data.card_index', 1)->assertJsonPath('data.tasks.0.status', 'todo')->json('data.id');

    $this->patchJson("/api/v1/backlog-cards/{$id}", ['title' => 'Big bug', 'description' => 'Text'])->assertOk()->assertJsonPath('data.title', 'Big bug');
    $this->postJson("/api/v1/backlog-cards/{$id}/move", ['backlog_uuid' => $this->a->bugs->uuid])->assertOk()->assertJsonPath('data.backlog_uuid', $this->a->bugs->uuid);
    $this->postJson("/api/v1/backlog-cards/{$id}/move", [])->assertUnprocessable();

    $this->postJson("/api/v1/backlog-cards/{$this->a->idea->id}/move", ['sprint_uuid' => $this->a->current->uuid, 'position' => 'top'])->assertCreated()
        ->assertJsonPath('data.tasks_count', 1)
        ->assertJsonPath('data.column.name', 'Todo')
        ->assertJsonPath('data.card_index', 0)
        ->assertJsonPath('data.tasks.0.assignees.0.name', 'Alpha owner');
    expect($this->a->card->fresh()->card_index)->toBe(1);
    expect(BacklogCard::find($this->a->idea->id))->toBeNull();
    expect(Log::pluck('description')->implode(' '))->not->toContain('logs.backlog')->not->toMatch('/<b>:/');
});
