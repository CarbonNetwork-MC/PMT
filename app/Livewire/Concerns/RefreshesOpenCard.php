<?php

namespace App\Livewire\Concerns;

use Livewire\Attributes\Locked;
use Livewire\Attributes\On;

/**
 * Shows changes of other people on an open card, without losing text that is being typed.
 * Used by the card modals of the board and the backlog.
 */
trait RefreshesOpenCard
{
    #[Locked]
    public $savedTitle = null;

    #[Locked]
    public $savedDescription = null;

    // Tasks keep their own state, a new version makes Livewire load that task again
    #[Locked]
    public array $taskVersions = [];

    public function mountRefreshesOpenCard(): void {
        $this->syncFields();
        $this->updateTaskVersions();
    }

    #[On('openCardChanged')]
    public function handleOpenCardChanged(): void {
        $this->card->refresh();
        $this->syncFields();
        $this->loadTasks();
        $this->updateTaskVersions();
    }

    /** Follow the saved card, except for fields in which someone is typing. */
    private function syncFields(): void {
        if ((string) $this->cardTitle === (string) $this->savedTitle) $this->cardTitle = $this->card->title;
        if ((string) $this->cardDescription === (string) $this->savedDescription) $this->cardDescription = $this->card->description;

        $this->savedTitle = $this->card->title;
        $this->savedDescription = $this->card->description;
    }

    private function updateTaskVersions(): void {
        $this->taskVersions = collect($this->columns)->flatMap(fn ($column) => $column['cards'])->mapWithKeys(fn ($task) => [
            $task->id => md5(json_encode([
                $task->only(['description', 'status', 'deadline', 'estimated_time', 'actual_time']),
                $task->assignees->pluck('user_uuid')->sort()->values(),
            ])),
        ])->all();
    }
}
