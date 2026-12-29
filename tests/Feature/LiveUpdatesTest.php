<?php

use App\Actions\MoveCard;
use App\Helpers\ProjectVersion;
use App\Livewire\Components\Backlog\Modal as BacklogModal;
use App\Livewire\Components\Board\Modal;
use App\Livewire\Projects\Backlog\Overview as Backlog;
use App\Livewire\Projects\Board\Board;
use App\Models\ColumnColor;
use App\Models\Log;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    // The logs table only accepts local, staging and production
    $this->app['env'] = 'local';

    $this->owner = User::create(['uuid' => (string) Str::uuid(), 'name' => 'Owner', 'email' => 'owner@example.test', 'password' => 'secret'])->fresh();
    $this->actingAs($this->owner);
    $this->color = ColumnColor::create(['name' => 'blue', 'text_color' => '500', 'background_color' => '100']);

    $this->makeProject = function () {
        $project = Project::create(['uuid' => (string) Str::uuid(), 'name' => 'Project', 'owner_uuid' => $this->owner->uuid]);
        $column = $project->columns()->create(['name' => 'Todo', 'position' => 1, 'column_type' => 'todo', 'color_id' => $this->color->id]);
        $sprint = $project->sprints()->create(['uuid' => (string) Str::uuid(), 'name' => 'Sprint', 'start_date' => now(), 'end_date' => now()->addWeek(), 'status' => 'active']);
        $card = $sprint->cards()->create(['title' => 'Card', 'description' => 'Text', 'column_id' => $column->id, 'card_index' => 0]);
        $backlog = $project->backlogs()->create(['uuid' => (string) Str::uuid(), 'name' => 'Ideas']);
        $backlogCard = $backlog->cards()->create(['title' => 'Idea', 'description' => 'Text', 'card_index' => 0]);

        return (object) compact('project', 'column', 'sprint', 'card', 'backlog', 'backlogCard');
    };
    $this->a = ($this->makeProject)();

    $this->board = fn () => Livewire::test(Board::class, ['uuid' => $this->a->project->uuid, 'sprintUuid' => $this->a->sprint->uuid]);
    $this->backlog = fn () => Livewire::test(Backlog::class, ['uuid' => $this->a->project->uuid]);
    $this->modals = [
        'board' => fn () => [Livewire::test(Modal::class, ['project' => $this->a->project, 'card' => $this->a->card->fresh(), 'users' => collect([$this->owner])]), $this->a->card],
        'backlog' => fn () => [Livewire::test(BacklogModal::class, ['project' => $this->a->project, 'card' => $this->a->backlogCard->fresh(), 'users' => collect([$this->owner])]), $this->a->backlogCard],
    ];
    $this->renews = function (Closure $change, ?Project $project = null) {
        $before = ProjectVersion::current($project ?? $this->a->project);
        $change();

        return ProjectVersion::current($project ?? $this->a->project) !== $before;
    };
});

test('pages can ask for the version of their own projects only', function () {
    $url = route('projects.version', $this->a->project->uuid);
    $this->getJson($url)->assertOk()->assertExactJson(['version' => ProjectVersion::current($this->a->project)]);

    $stranger = User::create(['uuid' => (string) Str::uuid(), 'name' => 'Stranger', 'email' => 'stranger@example.test', 'password' => 'secret'])->fresh();
    $this->actingAs($stranger)->getJson($url)->assertForbidden();

    auth()->logout();
    $this->getJson($url)->assertUnauthorized();
});

test('changes give the project a new version', function () {
    $modal = ($this->modals['board'])()[0];

    expect(($this->renews)(fn () => $modal->set('cardTitle', 'New')->call('saveTitle')))->toBeTrue();
    expect(($this->renews)(fn () => ($this->backlog)()->call('updateApprovalStatus', $this->a->backlogCard->id, 'Approved')))->toBeTrue();
    expect(($this->renews)(fn () => $this->a->column->update(['name' => 'Renamed'])))->toBeTrue();
    expect(($this->renews)(fn () => $this->a->project->columns()->create(['name' => 'Extra', 'position' => 2, 'column_type' => 'done', 'color_id' => $this->color->id])->delete()))->toBeTrue();
    expect(($this->renews)(fn () => ($this->board)()))->toBeFalse();
});

test('a card that comes from another project renews both projects', function (Closure $move) {
    $b = ($this->makeProject)();
    $inB = null;
    $inA = ($this->renews)(function () use ($move, $b, &$inB) {
        $inB = ($this->renews)(fn () => $move(app(MoveCard::class), $this->a, $b), $b->project);
    });

    expect([$inA, $inB])->toBe([true, true]);
})->with([
    'card to sprint' => fn ($move, $a, $b) => $move->cardToSprint($a->card, $b->sprint, $b->column->id, 'top'),
    'card to backlog' => fn ($move, $a, $b) => $move->cardToBacklog($a->card, $b->backlog, 'top'),
    'backlog card to sprint' => fn ($move, $a, $b) => $move->backlogCardToSprint($a->backlogCard, $b->sprint, $b->column->id, 'top'),
    'backlog card to backlog' => fn ($move, $a, $b) => $move->backlogCardToBacklog($a->backlogCard, $b->backlog, 'top'),
]);

test('the version changes only after the change is saved', function () {
    $during = null;
    $after = ($this->renews)(function () use (&$during) { DB::transaction(function () use (&$during) {
        $during = ($this->renews)(fn () => $this->a->column->update(['name' => 'Renamed']));
    }); });

    expect([$during, $after])->toBe([false, true]);
});

test('a deleted card is gone before the version changes', function (string $page, string $card) {
    $left = null;
    Log::created(function () use (&$left, $card) { $left = $this->a->{$card}->newQuery()->count(); });

    ($this->{$page})()->set('cardToModify', null)
        ->call($page === 'board' ? 'handleCardDelete' : 'deleteCard', $this->a->{$card}->id)
        ->call('confirmDeleteCard')->assertOk();

    expect($left)->toBe(0);
})->with([['board', 'card'], ['backlog', 'backlogCard']]);

test('the board shows changes of other people', function () {
    $board = ($this->board)()->assertSee('Card');
    $this->a->card->update(['title' => 'Changed elsewhere']);
    $this->a->sprint->cards()->create(['title' => 'Added elsewhere', 'column_id' => $this->a->column->id, 'card_index' => 1]);

    $board->call('refreshLive')->assertSee('Changed elsewhere')->assertSee('Added elsewhere')->assertNotDispatched('openCardChanged');
    $board->call('refreshLive')->assertSee('Added elsewhere');
});

test('the backlog shows changes of other people and stays in the same bucket', function () {
    $second = $this->a->project->backlogs()->create(['uuid' => (string) Str::uuid(), 'name' => 'Second']);
    $second->cards()->create(['title' => 'In second', 'card_index' => 0]);
    $page = ($this->backlog)()->call('openBacklog', $second->uuid);
    $second->cards()->update(['title' => 'Changed elsewhere']);
    $second->update(['name' => 'Renamed bucket']);

    $page->call('refreshLive')->assertSee('Changed elsewhere')->assertSee('Renamed bucket')->assertDontSee('In second');
});

test('an open card is closed when it moved away', function () {
    $other = $this->a->project->sprints()->create(['uuid' => (string) Str::uuid(), 'name' => 'Other', 'start_date' => now(), 'end_date' => now(), 'status' => 'active']);
    $board = ($this->board)()->call('handleCardSelected', ['cardId' => $this->a->card->id]);
    $board->call('refreshLive')->assertDispatched('openCardChanged')->assertSet('selectedCard.id', $this->a->card->id);
    $this->a->card->update(['sprint_uuid' => $other->uuid]);
    $board->call('refreshLive')->assertSet('selectedCard', null);

    $page = ($this->backlog)()->call('selectCard', $this->a->backlogCard->id);
    $page->call('refreshLive')->assertDispatched('openCardChanged');
    $this->a->backlogCard->update(['backlog_uuid' => ($this->makeProject)()->backlog->uuid]);
    $page->call('refreshLive')->assertSet('selectedCard', null);
});

test('an open card follows other people but keeps text that is being typed', function (string $page) {
    [$modal, $card] = ($this->modals[$page])();
    $modal->set('cardDescription', 'I am typing');
    $card->update(['title' => 'Title elsewhere', 'description' => 'Text elsewhere']);
    $task = $card->tasks()->create(['description' => 'Task elsewhere', 'status' => 'todo', 'task_index' => 0]);

    $modal->dispatch('openCardChanged')
        ->assertSet('cardTitle', 'Title elsewhere')->assertSet('cardDescription', 'I am typing')->assertSee('Task elsewhere');

    // Still typing on the second refresh, and following again after saving
    $modal->dispatch('openCardChanged')->assertSet('cardDescription', 'I am typing')->call('saveDescription');
    expect($card->fresh()->description)->toBe('I am typing');
    $card->fresh()->update(['description' => 'Text elsewhere again']);
    $modal->dispatch('openCardChanged')->assertSet('cardDescription', 'Text elsewhere again');
})->with(['board', 'backlog']);

test('only changed tasks on an open card are loaded again', function (string $page) {
    [, $card] = ($this->modals[$page])();
    $first = $card->tasks()->create(['description' => 'First', 'status' => 'todo', 'task_index' => 0]);
    $second = $card->tasks()->create(['description' => 'Second', 'status' => 'todo', 'task_index' => 1]);
    [$modal] = ($this->modals[$page])();
    $before = $modal->get('taskVersions');

    $first->update(['status' => 'done']);
    $second->update(['task_index' => 5]);
    $after = $modal->dispatch('openCardChanged')->get('taskVersions');

    expect($after[$first->id])->not->toBe($before[$first->id]);
    expect($after[$second->id])->toBe($before[$second->id]);
})->with(['board', 'backlog']);

test('the deadline of an open card is only saved when it is changed', function () {
    $this->a->card->update(['deadline' => '2027-01-10 12:30:45']);
    [$modal, $card] = ($this->modals['board'])();
    $deadline = fn () => $card->fresh()->deadline ? (string) $card->fresh()->deadline : null;

    // Clicking in and out of the field
    $modal->assertSet('deadlineInput', '2027-01-10T12:30')->call('updateCardDeadline');
    expect([$deadline(), Log::count()])->toBe(['2027-01-10 12:30:45', 0]);

    // Someone else changed it just before the field is left
    $card->fresh()->update(['deadline' => '2027-02-01 09:00:00']);
    $modal->call('updateCardDeadline');
    expect([$deadline(), Log::count()])->toBe(['2027-02-01 09:00:00', 0]);
    $modal->dispatch('openCardChanged')->assertSet('deadlineInput', '2027-02-01T09:00');

    // A date that is being filled in stays, and is saved once: Enter also leaves the field
    $modal->set('deadlineInput', '2027-03-01T10:00')->dispatch('openCardChanged')->assertSet('deadlineInput', '2027-03-01T10:00')
        ->call('updateCardDeadline')->call('updateCardDeadline');
    expect([$deadline(), Log::count()])->toBe(['2027-03-01 10:00:00', 1]);

    // Clearing it on purpose still works
    $modal->set('deadlineInput', '')->call('updateCardDeadline');
    expect([$deadline(), Log::count()])->toBe([null, 2]);
});
