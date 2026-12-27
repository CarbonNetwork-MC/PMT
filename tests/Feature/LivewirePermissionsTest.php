<?php

use App\Livewire\Components\Backlog\Modal as BacklogModal;
use App\Livewire\Components\Backlog\TaskCard as BacklogTaskCard;
use App\Livewire\Components\Board\Card as BoardCard;
use App\Livewire\Components\Board\Column;
use App\Livewire\Components\Board\Modal;
use App\Livewire\Components\Board\TaskCard;
use App\Livewire\Projects\Archive\Board as ArchiveBoard;
use App\Livewire\Projects\Archive\Overview as Archive;
use App\Livewire\Projects\Backlog\Overview as Backlog;
use App\Livewire\Projects\Board\Board;
use App\Livewire\Projects\Dashboard\Dashboard;
use App\Livewire\Projects\Settings\Admin;
use App\Livewire\Projects\Settings\API;
use App\Livewire\Projects\Settings\Columns\EditColumn;
use App\Livewire\Projects\Settings\Columns\NewColumn;
use App\Livewire\Projects\Settings\General;
use App\Livewire\Projects\Settings\Members;
use App\Livewire\Projects\Settings\ProjectColumns;
use App\Livewire\Projects\Sprints\NewSprint;
use App\Livewire\Projects\Sprints\Overview as Sprints;
use App\Models\CardAssignee;
use App\Models\ColumnColor;
use App\Models\Log;
use App\Models\Permission;
use App\Models\Project;
use App\Models\ProjectRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function permissionProject(User $owner, string $name): object {
    $project = Project::create(['uuid' => (string) Str::uuid(), 'name' => $name, 'owner_uuid' => $owner->uuid]);
    $color = ColumnColor::firstOrCreate(['name' => 'blue'], ['text_color' => '500', 'background_color' => '100']);
    $todo = $project->columns()->create(['name' => 'Todo', 'position' => 1, 'column_type' => 'todo', 'color_id' => $color->id]);
    $done = $project->columns()->create(['name' => 'Done', 'position' => 2, 'column_type' => 'done', 'color_id' => $color->id]);
    $sprint = fn (string $status, bool $archived = false) => $project->sprints()->create(['uuid' => (string) Str::uuid(), 'name' => $status, 'start_date' => now(), 'end_date' => now()->addWeek(), 'status' => $status, 'is_archived' => $archived]);
    [$planned, $active, $completed, $archived] = [$sprint('planned'), $sprint('active'), $sprint('completed'), $sprint('completed', true)];
    $card = $active->cards()->create(['title' => 'Card', 'column_id' => $todo->id, 'card_index' => 0]);
    $task = $card->tasks()->create(['description' => 'Task', 'status' => 'todo', 'task_index' => 0]);
    $oldCard = $completed->cards()->create(['title' => 'Old', 'column_id' => $todo->id, 'card_index' => 0]);
    $oldTask = $oldCard->tasks()->create(['description' => 'Old task', 'status' => 'todo', 'task_index' => 0]);
    $backlog = $project->backlogs()->create(['uuid' => (string) Str::uuid(), 'name' => 'Ideas']);
    $backlogCard = $backlog->cards()->create(['title' => 'Idea', 'card_index' => 0]);
    $backlogTask = $backlogCard->tasks()->create(['description' => 'Idea task', 'status' => 'todo', 'task_index' => 0]);

    return (object) compact('project', 'todo', 'done', 'planned', 'active', 'completed', 'archived', 'card', 'task', 'oldCard', 'oldTask', 'backlog', 'backlogCard', 'backlogTask');
}

/** Everything that the actions can change. */
function databaseState(): string {
    return collect(['projects', 'project_members', 'project_columns', 'sprints', 'cards', 'card_assignees', 'tasks', 'task_assignees', 'backlogs', 'backlog_cards', 'backlog_card_assignees', 'backlog_tasks', 'backlog_task_assignees', 'personal_access_tokens', 'logs'])
        ->mapWithKeys(fn ($table) => [$table => DB::table($table)->get()])->toJson();
}

beforeEach(function () {
    $this->seed(Database\Seeders\ProjectRoleSeeder::class);
    // The logs table only accepts local, staging and production
    $this->app['env'] = 'local';
    config(['app.env' => 'local']);

    $user = fn (string $name) => User::create(['uuid' => (string) Str::uuid(), 'name' => $name, 'email' => "{$name}@example.test", 'password' => 'secret'])->fresh();
    foreach (['owner', 'admin', 'member', 'stranger', 'appAdmin'] as $name) $this->{$name} = $user($name);
    Permission::create(['name' => 'manage-projects', 'display_name' => 'Manage', 'description' => 'Manage']);
    $this->appAdmin->givePermissionTo('manage-projects');

    $this->a = permissionProject($this->owner, 'Alpha');
    $this->b = permissionProject($this->stranger, 'Beta');
    foreach (['admin', 'member'] as $role) {
        $this->a->project->members()->create(['user_uuid' => $this->{$role}->uuid, 'project_role_id' => ProjectRole::where('slug', $role)->value('id')]);
    }

    $page = fn (string $component, array $extra = []) => fn () => Livewire::test($component, ['uuid' => $this->a->project->uuid, ...$extra]);
    $users = fn () => ['users' => collect([$this->owner, $this->admin, $this->member])];
    $this->open = [
        'sprints' => $page(Sprints::class),
        'new sprint' => $page(NewSprint::class),
        'archive' => $page(Archive::class),
        'archive board' => $page(ArchiveBoard::class, ['sprintUuid' => $this->a->archived->uuid]),
        'board' => $page(Board::class, ['sprintUuid' => $this->a->active->uuid]),
        'completed board' => $page(Board::class, ['sprintUuid' => $this->a->completed->uuid]),
        'backlog' => $page(Backlog::class),
        'dashboard' => $page(Dashboard::class),
        'general' => $page(General::class),
        'members' => $page(Members::class),
        'columns' => $page(ProjectColumns::class),
        'new column' => $page(NewColumn::class),
        'edit column' => $page(EditColumn::class, ['columnId' => $this->a->todo->id]),
        'admin' => $page(Admin::class),
        'api' => $page(API::class),
        'column' => fn () => Livewire::test(Column::class, ['column' => $this->a->todo, 'sprint' => $this->a->active, 'refreshKey' => 0, ...$users()]),
        'card' => fn () => Livewire::test(BoardCard::class, ['card' => $this->a->card, ...$users()]),
        'modal' => fn () => Livewire::test(Modal::class, ['project' => $this->a->project, 'card' => $this->a->card, ...$users()]),
        'task' => fn () => Livewire::test(TaskCard::class, ['task' => $this->a->task, ...$users()]),
        'backlog modal' => fn () => Livewire::test(BacklogModal::class, ['project' => $this->a->project, 'card' => $this->a->backlogCard, ...$users()]),
        'backlog task' => fn () => Livewire::test(BacklogTaskCard::class, ['task' => $this->a->backlogTask, ...$users()]),
    ];

    // Opens the page as someone who may do everything, and continues as $user: the worst case, with every dialog already open
    $this->attempt = function (User $user, string $page, Closure $prepare, Closure $action) {
        $this->actingAs($this->owner);
        $component = $this->open[$page]();
        $prepare($component, $this->a);
        $this->actingAs($user);
        $before = databaseState();
        $action($component, $this->a);

        return databaseState() !== $before;
    };
});

$nothing = fn () => null;

// page, who may do it, preparation by the owner, action
$managerActions = [
    'edit sprint' => ['sprints', true, fn ($c, $p) => $c->call('editSprint', $p->planned->uuid), fn ($c) => $c->set('name', 'New')->call('updateSprint')],
    'delete sprint' => ['sprints', true, fn ($c, $p) => $c->call('deleteSprint', $p->planned->uuid), fn ($c) => $c->call('destroySprint')],
    'start sprint' => ['sprints', true, $nothing, fn ($c, $p) => $c->call('startSprint', $p->planned->uuid)],
    'complete sprint' => ['sprints', true, fn ($c, $p) => $c->call('completeSprint', $p->active->uuid), fn ($c) => $c->call('confirmCompleteSprint')],
    'archive sprint' => ['sprints', true, $nothing, fn ($c, $p) => $c->call('archiveSprint', $p->completed->uuid)],
    'create sprint' => ['new sprint', true, $nothing, fn ($c) => $c->set('name', 'X')->set('start_date', '2027-01-01')->set('end_date', '2027-01-02')->call('createSprint')],
    'delete archived sprint' => ['archive', false, fn ($c, $p) => $c->call('deleteSprint', $p->archived->uuid), fn ($c) => $c->call('destroySprint')],
    'unarchive sprint' => ['archive', false, $nothing, fn ($c, $p) => $c->call('unarchiveSprint', $p->archived->uuid)],
    'delete card' => ['board', false, fn ($c, $p) => $c->call('handleCardDelete', ['cardId' => $p->card->id]), fn ($c) => $c->call('confirmDeleteCard')],
    'delete task' => ['board', false, fn ($c, $p) => $c->call('handleTaskDelete', ['taskId' => $p->task->id]), fn ($c) => $c->call('confirmDeleteTask')],
    'move card from menu' => ['card', false, $nothing, fn ($c, $p) => $c->set('sprintOrBacklog', 'backlog')->set('selectedEntityUuid', $p->backlog->uuid)->call('moveCard')],
    'move card from modal' => ['modal', false, $nothing, fn ($c, $p) => $c->set('sprintOrBacklog', 'sprint')->set('selectedEntityUuid', $p->planned->uuid)->set('column', $p->done->id)->call('moveCard')],
    'delete backlog card' => ['backlog', false, fn ($c, $p) => $c->call('deleteCard', $p->backlogCard->id), fn ($c) => $c->call('confirmDeleteCard')],
    'delete backlog task' => ['backlog', false, fn ($c, $p) => $c->call('handleBacklogTaskDelete', ['taskId' => $p->backlogTask->id]), fn ($c) => $c->call('confirmDeleteTask')],
    'move backlog card' => ['backlog', false, $nothing, fn ($c, $p) => $c->call('moveBacklogCardRequested', $p->backlogCard->id, 'sprint', $p->active->uuid, $p->todo->id, 'top')],
    'general settings' => ['general', true, $nothing, fn ($c) => $c->set('isProjectOwner', true)->set('name', 'X')->call('save')],
    'add member' => ['members', true, $nothing, fn ($c) => $c->set('isProjectOwner', true)->set('newMemberUuid', User::where('name', 'stranger')->value('uuid'))->call('addMember')],
    'remove column' => ['columns', true, $nothing, fn ($c, $p) => $c->set('isProjectOwner', true)->set('removeColumnId', $p->done->id)->call('confirmRemoveColumn')],
    'add column' => ['new column', true, $nothing, fn ($c) => $c->set('name', 'X')->set('columnType', 'doing')->call('save')],
    'edit column' => ['edit column', true, $nothing, fn ($c) => $c->set('name', 'X')->call('update')],
    'create token' => ['api', true, $nothing, fn ($c) => $c->set('tokenName', 'X')->call('generateApiToken')],
];

test('project admins and the owner can do it, members cannot', function (string $page, bool $appAdmin, Closure $prepare, Closure $action) {
    expect(($this->attempt)($this->member, $page, $prepare, $action))->toBeFalse();
    expect(($this->attempt)($this->appAdmin, $page, $prepare, $action))->toBe($appAdmin);
})->with($managerActions);

test('allowed people succeed', function (string $page, bool $appAdmin, Closure $prepare, Closure $action, string $role) {
    expect(($this->attempt)($this->{$role}, $page, $prepare, $action))->toBeTrue();
})->with($managerActions)->with(['admin', 'owner']);

$ownerActions = [
    'change role' => ['members', fn ($c) => $c->call('changeRole', User::where('name', 'member')->value('uuid')), fn ($c) => $c->set('isProjectOwner', true)->call('confirmChangeRole')],
    'remove member' => ['members', fn ($c) => $c->call('removeMember', User::where('name', 'member')->value('uuid')), fn ($c) => $c->set('isProjectOwner', true)->call('confirmRemoveMember')],
    'change owner' => ['admin', fn ($c) => $c->set('newOwnerId', User::where('name', 'member')->value('uuid')), fn ($c) => $c->call('confirmChangeOwner')],
    'delete project' => ['admin', $nothing, fn ($c) => $c->call('confirmDeleteProject')],
];

test('only the owner and app admins can do it', function (string $page, Closure $prepare, Closure $action, string $role, bool $allowed) {
    expect(($this->attempt)($this->{$role}, $page, $prepare, $action))->toBe($allowed);
})->with($ownerActions)->with([['owner', true], ['appAdmin', true], ['admin', false], ['member', false]]);

$memberActions = [
    'reorder board' => ['board', fn ($c, $p) => $c->call('updateCardOrder', [['value' => $p->done->id, 'items' => [['value' => $p->card->id, 'order' => 1]]]])],
    'copy card' => ['board', fn ($c, $p) => $c->call('handleCardCopy', ['cardId' => $p->card->id])],
    'copy task' => ['board', fn ($c, $p) => $c->call('handleTaskCopy', ['taskId' => $p->task->id])],
    'convert task' => ['board', fn ($c, $p) => $c->call('handleTaskConvertToCard', ['taskId' => $p->task->id])],
    'add card' => ['column', fn ($c) => $c->set('cardName', 'X')->call('addCard')],
    'assign card to me' => ['card', fn ($c) => $c->call('assignToMe')],
    'assign card' => ['card', fn ($c) => $c->call('toggleAssignee', User::where('name', 'admin')->value('uuid'), true)],
    'card deadline' => ['card', fn ($c) => $c->set('deadlineInput', '2027-01-01T10:00')->call('updateCardDeadline')],
    'card title' => ['modal', fn ($c) => $c->set('cardTitle', 'X')->call('saveTitle')],
    'card approval' => ['modal', fn ($c) => $c->call('updateApprovalStatus', 'Approved')],
    'add task' => ['modal', fn ($c) => $c->call('addTask', 'todo')->set('taskName', 'X')->call('addTaskToColumn')],
    'reorder tasks' => ['modal', fn ($c, $p) => $c->call('updateCardOrder', [['value' => 'done', 'items' => [['value' => $p->task->id, 'order' => 1]]]])],
    'task title' => ['task', fn ($c) => $c->set('taskTitle', 'X')->call('updateTitle')],
    'create bucket' => ['backlog', fn ($c) => $c->set('bucketName', 'X')->call('createBucket')],
    'edit bucket' => ['backlog', fn ($c, $p) => $c->call('editBucket', $p->backlog->uuid)->set('bucketName', 'X')->call('updateBucket')],
    'create backlog card' => ['backlog', fn ($c) => $c->set('cardTitle', 'X')->call('createCard')],
    'copy backlog card' => ['backlog', fn ($c, $p) => $c->call('makeACopy', $p->backlogCard->id)],
    'copy backlog task' => ['backlog', fn ($c, $p) => $c->call('handleBacklogTaskCopy', ['taskId' => $p->backlogTask->id])],
    'assign backlog card to me' => ['backlog', fn ($c, $p) => $c->call('assignToMe', $p->backlogCard->id)],
    'convert backlog task' => ['backlog', fn ($c, $p) => $c->call('handleTaskConvertToBacklogCard', ['taskId' => $p->backlogTask->id])],
    'backlog card title' => ['backlog modal', fn ($c) => $c->set('cardTitle', 'X')->call('saveTitle')],
    'reorder backlog tasks' => ['backlog modal', fn ($c, $p) => $c->call('updateCardOrder', [['value' => 'done', 'items' => [['value' => $p->backlogTask->id, 'order' => 1]]]])],
    'backlog task title' => ['backlog task', fn ($c) => $c->set('taskTitle', 'X')->call('updateTitle')],
];

test('members can still do their work', function (string $page, Closure $action) {
    expect(($this->attempt)($this->member, $page, fn () => null, $action))->toBeTrue();
    expect(Log::where('project_uuid', '!=', $this->a->project->uuid)->exists())->toBeFalse();
})->with($memberActions);

test('strangers cannot do anything on a page that is still open', function () {
    foreach (array_keys($this->open) as $page) {
        $this->actingAs($this->owner);
        $component = $this->open[$page]();
        $this->actingAs($this->stranger);
        $component->call('$refresh')->assertForbidden();
    }
});

test('records of another project cannot be used', function () {
    $this->actingAs($this->owner);
    $before = databaseState();
    $b = $this->b;

    $refused = function (string $page, string $method, ...$arguments) {
        try {
            $this->open[$page]()->call($method, ...$arguments)->call('$refresh');
        } catch (Illuminate\Database\Eloquent\ModelNotFoundException|Illuminate\Support\ItemNotFoundException) {
        }
    };

    $refused('board', 'handleCardCopy', ['cardId' => $b->card->id]);
    $refused('board', 'handleTaskCopy', ['taskId' => $b->task->id]);
    $refused('backlog', 'handleBacklogTaskCopy', ['taskId' => $b->backlogTask->id]);
    $refused('backlog', 'assignToMe', $b->backlogCard->id);
    $refused('board', 'handleTaskConvertToCard', ['taskId' => $b->task->id]);
    $refused('board', 'updateCardOrder', [['value' => $this->a->todo->id, 'items' => [['value' => $b->card->id, 'order' => 5]]]]);
    $refused('board', 'updateCardOrder', [['value' => $b->todo->id, 'items' => [['value' => $this->a->card->id, 'order' => 5]]]]);
    $refused('backlog', 'makeACopy', $b->backlogCard->id);
    $refused('backlog', 'handleTaskConvertToBacklogCard', ['taskId' => $b->backlogTask->id]);
    $refused('backlog', 'moveBacklogCardRequested', $b->backlogCard->id, 'backlog', $this->a->backlog->uuid, null, 'top');
    $refused('backlog', 'moveBacklogCardRequested', $this->a->backlogCard->id, 'backlog', $b->backlog->uuid, null, 'top');
    $refused('backlog', 'editBucket', $b->backlog->uuid);
    $refused('backlog', 'removeBucket', $b->backlog->uuid);
    $refused('backlog', 'openBacklog', $b->backlog->uuid);
    $refused('sprints', 'startSprint', $b->planned->uuid);

    $this->open['board']()->call('handleCardSelected', ['cardId' => $b->card->id])->assertSet('selectedCard', null);
    $this->open['archive board']()->call('handleCardSelected', ['cardId' => $b->card->id])->assertSet('selectedCard', null);
    $this->open['board']()->call('handleCardDelete', ['cardId' => $b->card->id])->assertSet('cardToModify', null);
    $this->open['backlog']()->call('deleteCard', $b->backlogCard->id)->assertSet('cardToModify', null);
    foreach (['card', 'modal'] as $page) {
        $this->open[$page]()->set('sprintOrBacklog', 'sprint')->set('selectedEntityUuid', $b->active->uuid)->set('column', $b->todo->id)->call('moveCard');
    }
    foreach (['card', 'modal', 'task', 'backlog modal', 'backlog task'] as $page) {
        $this->open[$page]()->call('toggleAssignee', $this->stranger->uuid, true);
    }
    $this->open['admin']()->set('newOwnerId', $this->stranger->uuid)->call('confirmChangeOwner');

    expect(databaseState())->toBe($before);
});

test('reordering tasks only touches the tasks of the open card', function () {
    $this->actingAs($this->owner);
    $this->open['modal']()->call('updateCardOrder', [['value' => 'done', 'items' => [['value' => $this->b->task->id, 'order' => 5]]]]);
    $this->open['backlog modal']()->call('updateCardOrder', [['value' => 'done', 'items' => [['value' => $this->b->backlogTask->id, 'order' => 5]]]]);

    expect($this->b->task->fresh()->status)->toBe('todo');
    expect($this->b->backlogTask->fresh()->status)->toBe('todo');
});

test('a column of another project cannot be removed', function () {
    $this->actingAs($this->owner);
    expect(fn () => $this->open['columns']()->set('removeColumnId', $this->b->todo->id)->call('confirmRemoveColumn'))
        ->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);
    expect($this->b->todo->fresh())->not->toBeNull();
});

test('pages do not open a sprint or column of another project', function () {
    $this->actingAs($this->owner);
    $a = $this->a->project->uuid;

    $this->get(route('projects.board.render', [$a, $this->b->active->uuid]))->assertNotFound();
    $this->get(route('projects.archive.board.render', [$a, $this->b->archived->uuid]))->assertNotFound();
    $this->get(route('projects.settings.columns.edit.render', [$a, $this->b->todo->id]))->assertNotFound();
    $this->get(route('projects.board.render', [$a, $this->a->active->uuid]))->assertOk();
    $this->get(route('projects.archive.board.render', [$a, $this->a->archived->uuid]))->assertOk();
});

test('the board of a completed sprint is read only', function () {
    $this->actingAs($this->owner);
    $before = databaseState();

    $this->open['completed board']()
        ->call('updateCardOrder', [['value' => $this->a->done->id, 'items' => [['value' => $this->a->oldCard->id, 'order' => 5]]]])
        ->call('handleCardCopy', ['cardId' => $this->a->oldCard->id])
        ->call('handleTaskCopy', ['taskId' => $this->a->oldTask->id])
        ->call('handleTaskConvertToCard', ['taskId' => $this->a->oldTask->id])
        ->call('handleCardDelete', ['cardId' => $this->a->oldCard->id])->call('confirmDeleteCard');
    $users = ['users' => collect([$this->owner])];
    Livewire::test(Modal::class, ['project' => $this->a->project, 'card' => $this->a->oldCard, ...$users])->set('cardTitle', 'X')->call('saveTitle')->call('assignToMe')->call('updateApprovalStatus', 'Approved');
    Livewire::test(BoardCard::class, ['card' => $this->a->oldCard, ...$users])->call('assignToMe')->call('clearAssignees');
    Livewire::test(TaskCard::class, ['task' => $this->a->oldTask, ...$users])->set('taskTitle', 'X')->call('updateTitle')->call('assignToMe');

    expect(databaseState())->toBe($before);
});

test('sprint steps cannot be skipped', function () {
    $this->actingAs($this->owner);
    $before = databaseState();

    $this->open['sprints']()
        ->call('startSprint', $this->a->completed->uuid)
        ->call('completeSprint', $this->a->planned->uuid)->call('confirmCompleteSprint')
        ->call('archiveSprint', $this->a->active->uuid)
        ->call('editSprint', $this->a->active->uuid)->set('status', 'completed')->call('updateSprint');

    expect(databaseState())->toBe($before);
});

test('changing or removing a member leaves their other projects alone', function () {
    $roles = ProjectRole::pluck('id', 'slug');
    $this->b->project->members()->create(['user_uuid' => $this->member->uuid, 'project_role_id' => $roles['member']]);
    $roleIn = fn (object $p) => $p->project->members()->where('user_uuid', $this->member->uuid)->value('project_role_id');
    $this->actingAs($this->owner);

    // The dialog starts with the current role, the select sends the id of the new one
    $this->open['members']()->call('changeRole', $this->member->uuid)->set('newRole', $roles['admin'])->call('confirmChangeRole');
    expect($roleIn($this->a))->toBe($roles['admin']);
    expect($roleIn($this->b))->toBe($roles['member']);

    $this->open['members']()->call('removeMember', $this->member->uuid)->call('confirmRemoveMember');
    expect($roleIn($this->a))->toBeNull();
    expect($roleIn($this->b))->toBe($roles['member']);
});

test('someone who is demoted loses access on an open page', function () {
    $this->actingAs($this->admin);
    $page = $this->open['sprints']();
    $this->a->project->members()->where('user_uuid', $this->admin->uuid)->update(['project_role_id' => ProjectRole::where('slug', 'member')->value('id')]);

    $page->call('startSprint', $this->a->planned->uuid);
    expect($this->a->planned->fresh()->status)->toBe('planned');
});
