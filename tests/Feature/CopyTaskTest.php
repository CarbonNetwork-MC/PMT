<?php

use App\Livewire\Components\Backlog\TaskCard as BacklogTaskCard;
use App\Livewire\Components\Board\TaskCard;
use App\Livewire\Projects\Backlog\Overview as Backlog;
use App\Livewire\Projects\Board\Board;
use App\Models\ColumnColor;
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
    $color = ColumnColor::create(['name' => 'blue', 'text_color' => '500', 'background_color' => '100']);
    $column = $this->project->columns()->create(['name' => 'Todo', 'position' => 1, 'column_type' => 'todo', 'color_id' => $color->id]);
    $this->sprint = $this->project->sprints()->create(['uuid' => (string) Str::uuid(), 'name' => 'Sprint', 'start_date' => now(), 'end_date' => now()->addWeek(), 'status' => 'active']);
    $this->card = $this->sprint->cards()->create(['title' => 'Card', 'column_id' => $column->id]);
    $this->backlogCard = $this->project->backlogs()->create(['uuid' => (string) Str::uuid(), 'name' => 'Ideas'])->cards()->create(['title' => 'Idea']);
});

test('the copy button of a task is handled by the board', function () {
    $task = $this->card->tasks()->create(['description' => 'Task', 'status' => 'doing', 'task_index' => 3, 'estimated_time' => 60, 'actual_time' => 30, 'deadline' => '2027-01-01 10:00:00']);
    $task->assignees()->create(['user_uuid' => $this->owner->uuid]);

    Livewire::test(TaskCard::class, ['task' => $task, 'users' => collect([$this->owner])])
        ->call('makeACopy')->assertDispatched('taskCopyInitiated', ['taskId' => $task->id]);
    Livewire::test(Board::class, ['uuid' => $this->project->uuid, 'sprintUuid' => $this->sprint->uuid])
        ->dispatch('taskCopyInitiated', ['taskId' => $task->id])->assertOk();

    $copy = $this->card->tasks()->latest('id')->first();
    expect($this->card->tasks()->count())->toBe(2);
    expect($copy->only(['status', 'task_index', 'estimated_time', 'actual_time']))->toEqual(['status' => 'doing', 'task_index' => 4, 'estimated_time' => 60, 'actual_time' => 30]);
    expect((string) $copy->deadline)->toBe((string) $task->fresh()->deadline);
    expect($copy->description)->toBe('Task (Copy)');
    expect($copy->assignees()->pluck('user_uuid')->all())->toBe([$this->owner->uuid]);
    expect(Log::sole()->description)->toContain('was copied on card <b>Card</b>');
});

test('the copy button of a backlog task is handled by the backlog page', function () {
    $task = $this->backlogCard->tasks()->create(['description' => 'Task', 'status' => 'doing', 'task_index' => 3]);
    $task->assignees()->create(['user_uuid' => $this->owner->uuid]);

    Livewire::test(BacklogTaskCard::class, ['task' => $task, 'users' => collect([$this->owner])])
        ->call('makeACopy')->assertDispatched('backlogTaskCopyInitiated', ['taskId' => $task->id]);
    Livewire::test(Backlog::class, ['uuid' => $this->project->uuid])
        ->dispatch('backlogTaskCopyInitiated', ['taskId' => $task->id])->assertOk();

    $copy = $this->backlogCard->tasks()->latest('id')->first();
    expect($copy->only(['description', 'status', 'task_index']))->toEqual(['description' => 'Task (Copy)', 'status' => 'doing', 'task_index' => 4]);
    expect($copy->assignees()->pluck('user_uuid')->all())->toBe([$this->owner->uuid]);
    expect(Log::sole()->description)->toContain('was copied on card <b>Idea</b> in backlog <b>Ideas</b>');
});

test('the assign button in the backlog list assigns the card once', function () {
    $button = "assignToMe('{$this->backlogCard->id}')";

    Livewire::test(Backlog::class, ['uuid' => $this->project->uuid])
        ->assertSee($button)
        ->call('assignToMe', $this->backlogCard->id)
        ->call('assignToMe', $this->backlogCard->id)
        ->assertOk();

    expect($this->backlogCard->assignees()->pluck('user_uuid')->all())->toBe([$this->owner->uuid]);
    expect(Log::count())->toBe(1);
});
