<?php

use App\Livewire\Components\Board\Card as BoardCard;
use App\Livewire\Components\Board\Modal;
use App\Livewire\Projects\Backlog\Overview as BacklogOverview;
use App\Livewire\Projects\Sprints\Overview;
use App\Models\Log;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    // The logs table only accepts local, staging and production
    $this->app['env'] = 'local';

    $this->owner = User::create(['uuid' => (string) Str::uuid(), 'name' => 'Owner', 'email' => 'owner@example.test', 'password' => 'secret'])->fresh();
    $this->actingAs($this->owner);

    $this->project = Project::create(['uuid' => (string) Str::uuid(), 'name' => 'Alpha', 'owner_uuid' => $this->owner->uuid]);
    $this->todo = $this->project->columns()->create(['name' => 'Todo', 'position' => 1, 'column_type' => 'todo']);
    $this->doing = $this->project->columns()->create(['name' => 'Doing', 'position' => 2, 'column_type' => 'doing']);

    $sprint = fn (string $name) => $this->project->sprints()->create(['uuid' => (string) Str::uuid(), 'name' => $name, 'start_date' => now(), 'end_date' => now()->addWeek(), 'status' => 'active']);
    $this->sprint = $sprint('Current');
    $this->otherSprint = $sprint('Other');
    $this->backlog = $this->project->backlogs()->create(['uuid' => (string) Str::uuid(), 'name' => 'Ideas']);

    $this->card = $this->sprint->cards()->create(['title' => 'Moved', 'column_id' => $this->todo->id, 'card_index' => 0]);
    foreach (['A', 'B'] as $index => $title) {
        $this->sprint->cards()->create(['title' => $title, 'column_id' => $this->doing->id, 'card_index' => $index]);
        $this->backlog->cards()->create(['title' => $title, 'card_index' => $index]);
    }
    $this->unrelated = $this->otherSprint->cards()->create(['title' => 'Unrelated', 'column_id' => $this->doing->id, 'card_index' => 0]);

    $this->board = fn (string $component) => Livewire::test(
        $component,
        $component === Modal::class
            ? ['project' => $this->project, 'card' => $this->card, 'users' => collect([$this->owner])]
            : ['card' => $this->card, 'users' => collect([$this->owner])]
    );
    $this->order = fn ($cards) => $cards->orderBy('card_index')->pluck('card_index', 'title')->all();
});

test('moving a card to a sprint column gives every card its own position', function (string $component, string $position, array $expected) {
    ($this->board)($component)
        ->set('sprintOrBacklog', 'sprint')
        ->set('selectedEntityUuid', $this->sprint->uuid)
        ->set('column', $this->doing->id)
        ->set('position', $position)
        ->call('moveCard');

    expect(($this->order)($this->sprint->cards()->where('column_id', $this->doing->id)))->toBe($expected);
    // The column is shared by all sprints, their cards must stay where they are
    expect($this->unrelated->fresh()->card_index)->toBe(0);
})->with(['modal' => [Modal::class], 'card menu' => [BoardCard::class]])->with([
    'top' => ['top', ['Moved' => 0, 'A' => 1, 'B' => 2]],
    'bottom' => ['bottom', ['A' => 0, 'B' => 1, 'Moved' => 2]],
]);

test('moving the first card to the top of its own column keeps it first', function (string $component) {
    $this->card->update(['column_id' => $this->doing->id]);
    $this->sprint->cards()->where('title', '!=', 'Moved')->increment('card_index');

    ($this->board)($component)
        ->set('sprintOrBacklog', 'sprint')
        ->set('selectedEntityUuid', $this->sprint->uuid)
        ->set('column', $this->doing->id)
        ->set('position', 'top')
        ->call('moveCard');

    expect($this->card->fresh()->card_index)->toBe(0);
    expect(array_keys(($this->order)($this->sprint->cards())))->toBe(['Moved', 'A', 'B']);
})->with(['modal' => [Modal::class], 'card menu' => [BoardCard::class]]);

test('moving a card to the top of a backlog shifts the other cards', function (string $component) {
    ($this->board)($component)
        ->set('sprintOrBacklog', 'backlog')
        ->set('selectedEntityUuid', $this->backlog->uuid)
        ->set('position', 'top')
        ->call('moveCard');

    expect(($this->order)($this->backlog->cards()))->toBe(['Moved' => 0, 'A' => 1, 'B' => 2]);
    expect($this->card->fresh())->toBeNull();
})->with(['modal' => [Modal::class], 'card menu' => [BoardCard::class]]);

test('completing a sprint can switch from sprint back to backlog', function () {
    Livewire::test(Overview::class, ['uuid' => $this->project->uuid])
        ->call('completeSprint', $this->sprint->uuid)
        ->set('completeSprintAction', 'sprint')
        ->assertSet('entityUuid', $this->otherSprint->uuid)
        ->set('completeSprintAction', 'backlog')
        ->assertSet('entityUuid', $this->backlog->uuid);
});

test('the backlog page moves cards to a sprint and to another backlog', function () {
    $other = $this->project->backlogs()->create(['uuid' => (string) Str::uuid(), 'name' => 'Bugs']);
    [$a, $b] = $this->backlog->cards()->orderBy('card_index')->get()->all();

    Livewire::test(BacklogOverview::class, ['uuid' => $this->project->uuid])
        ->call('moveBacklogCardRequested', $a->id, 'sprint', $this->sprint->uuid, $this->doing->id, 'top')
        ->call('moveBacklogCardRequested', $b->id, 'backlog', $other->uuid, null, 'bottom');

    expect(($this->order)($this->sprint->cards()->where('column_id', $this->doing->id)))->toHaveCount(2);
    expect($this->sprint->cards()->where('column_id', $this->doing->id)->orderBy('card_index')->pluck('title')->all())->toBe(['A', 'A', 'B']);
    expect($b->fresh()->backlog_uuid)->toBe($other->uuid);
    expect(Log::pluck('user_uuid')->unique()->all())->toBe([$this->owner->uuid]);
    expect(Log::whereNotNull('token_id')->exists())->toBeFalse();
});

test('completing a sprint on the page moves its incomplete cards', function () {
    Livewire::test(Overview::class, ['uuid' => $this->project->uuid])
        ->call('completeSprint', $this->sprint->uuid)
        ->call('confirmCompleteSprint')
        ->assertSet('showCompleteSprintModal', false);

    expect($this->sprint->fresh()->status)->toBe('completed');
    expect($this->sprint->cards()->count())->toBe(0);
    expect($this->backlog->cards()->count())->toBe(5);
});

test('a cancelled attempt does not move the cards of the wrong sprint', function () {
    $this->unrelated->delete();

    Livewire::test(Overview::class, ['uuid' => $this->project->uuid])
        ->call('completeSprint', $this->sprint->uuid)
        ->set('showCompleteSprintModal', false)
        ->call('completeSprint', $this->otherSprint->uuid)
        ->assertSet('incompleteTasks', null)
        ->call('confirmCompleteSprint');

    expect($this->otherSprint->fresh()->status)->toBe('completed');
    expect($this->sprint->fresh()->status)->toBe('active');
    expect($this->sprint->cards()->count())->toBe(3);
});

test('a sprint with incomplete cards stays active when there is no backlog', function () {
    $this->backlog->delete();

    Livewire::test(Overview::class, ['uuid' => $this->project->uuid])
        ->call('completeSprint', $this->sprint->uuid)
        ->call('confirmCompleteSprint');

    expect($this->sprint->fresh()->status)->toBe('active');
    expect($this->sprint->cards()->count())->toBe(3);
});
