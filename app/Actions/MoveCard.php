<?php

namespace App\Actions;

use App\Helpers\ActivityLog;
use App\Helpers\ProjectVersion;
use App\Models\Backlog;
use App\Models\BacklogCard;
use App\Models\Card;
use App\Models\Sprint;
use Illuminate\Support\Facades\DB;

/**
 * Moves cards between sprints and backlogs, used by both the board and the API.
 * Position is 'top' or 'bottom'.
 *
 * The log goes to the project that the card came from, so the target project needs its own new version.
 */
class MoveCard
{
    public function cardToSprint(Card $card, Sprint $sprint, int $columnId, string $position): Card {
        return DB::transaction(function () use ($card, $sprint, $columnId, $position) {
            // Reload, the card on screen can be older than the one in the database
            $card = Card::lockForUpdate()->findOrFail($card->id);
            $column = $sprint->project->columns()->findOrFail($columnId);
            $from = ['fromSprint' => $card->sprint->name, 'fromColumn' => $card->column->name];
            $project = $card->sprint->project;

            // Columns are shared by all sprints, so only look at the cards of the target sprint
            $index = $this->makeRoom(
                $sprint->cards()->where('column_id', $column->id)->where('id', '!=', $card->id),
                $position
            );

            $changes = ['sprint_uuid' => $sprint->uuid, 'column_id' => $column->id, 'card_index' => $index];
            $card->update($changes);

            ActivityLog::write($project, 'update', 'cards', $changes, 'logs.board.card_moved_sprints', [
                'card' => $card->title,
                'toSprint' => $sprint->name,
                'toColumn' => $column->name,
                ...$from,
            ], ['sprint_uuid' => $sprint->uuid, 'card_id' => $card->id]);
            ProjectVersion::renew($sprint->project_uuid);

            return $card;
        });
    }

    public function cardToBacklog(Card $card, Backlog $backlog, string $position): BacklogCard {
        return DB::transaction(function () use ($card, $backlog, $position) {
            $card = Card::lockForUpdate()->findOrFail($card->id);

            $backlogCard = $backlog->cards()->create([
                'title' => $card->title,
                'description' => $card->description,
                'approval_status' => $card->approval_status,
                'card_index' => $this->makeRoom($backlog->cards(), $position),
            ]);
            $this->copyTasksAndAssignees($card, $backlogCard);

            ActivityLog::write($card->sprint->project, 'create', 'backlog_cards', [
                'title' => $backlogCard->title,
                'moved_from_card_id' => $card->id,
            ], 'logs.board.card_moved_backlog', [
                'card' => $card->title,
                'fromSprint' => $card->sprint->name,
                'fromColumn' => $card->column->name,
                'toBacklog' => $backlog->name,
            ], ['backlog_uuid' => $backlog->uuid, 'card_id' => $card->id, 'backlog_card_id' => $backlogCard->id]);

            $card->delete();
            ProjectVersion::renew($backlog->project_uuid);

            return $backlogCard;
        });
    }

    public function backlogCardToSprint(BacklogCard $backlogCard, Sprint $sprint, int $columnId, string $position): Card {
        return DB::transaction(function () use ($backlogCard, $sprint, $columnId, $position) {
            $backlogCard = BacklogCard::lockForUpdate()->findOrFail($backlogCard->id);
            $column = $sprint->project->columns()->findOrFail($columnId);

            $card = $sprint->cards()->create([
                'title' => $backlogCard->title,
                'description' => $backlogCard->description,
                'column_id' => $column->id,
                'approval_status' => $backlogCard->approval_status,
                'card_index' => $this->makeRoom($sprint->cards()->where('column_id', $column->id), $position),
            ]);
            $this->copyTasksAndAssignees($backlogCard, $card);

            ActivityLog::write($backlogCard->backlog->project, 'update', 'backlog_cards', [
                'title' => $backlogCard->title,
                'moved_to_sprint_card_id' => $card->id,
            ], 'logs.backlog.card_moved_sprints', [
                'card' => $backlogCard->title,
                'fromBacklog' => $backlogCard->backlog->name,
                'toSprint' => $sprint->name,
                'toColumn' => $column->name,
            ], [
                'backlog_uuid' => $backlogCard->backlog_uuid,
                'backlog_card_id' => $backlogCard->id,
                'sprint_uuid' => $sprint->uuid,
                'card_id' => $card->id,
            ]);

            $backlogCard->delete();
            ProjectVersion::renew($sprint->project_uuid);

            return $card;
        });
    }

    public function backlogCardToBacklog(BacklogCard $backlogCard, Backlog $backlog, string $position): BacklogCard {
        return DB::transaction(function () use ($backlogCard, $backlog, $position) {
            $backlogCard = BacklogCard::lockForUpdate()->findOrFail($backlogCard->id);
            $from = $backlogCard->backlog;

            $backlogCard->update([
                'backlog_uuid' => $backlog->uuid,
                'card_index' => $this->makeRoom($backlog->cards()->where('id', '!=', $backlogCard->id), $position),
            ]);

            ActivityLog::write($from->project, 'update', 'backlog_cards', [
                'title' => $backlogCard->title,
                'moved_to_backlog_uuid' => $backlog->uuid,
            ], 'logs.backlog.card_moved_backlog', [
                'card' => $backlogCard->title,
                'fromBacklog' => $from->name,
                'toBacklog' => $backlog->name,
            ], ['backlog_uuid' => $backlog->uuid, 'backlog_card_id' => $backlogCard->id]);
            ProjectVersion::renew($backlog->project_uuid);

            return $backlogCard;
        });
    }

    /**
     * Returns the index for the moved card, and shifts the other cards when it goes on top.
     */
    private function makeRoom($otherCards, string $position): int {
        if ($position !== 'top') return ($otherCards->max('card_index') ?? -1) + 1;

        $otherCards->increment('card_index');

        return 0;
    }

    private function copyTasksAndAssignees(Card|BacklogCard $from, Card|BacklogCard $to): void {
        foreach ($from->tasks()->with('assignees')->get() as $task) {
            $copy = $to->tasks()->create($task->only(['description', 'status', 'task_index']));
            $copy->assignees()->createMany($task->assignees->map->only('user_uuid'));
        }

        $to->assignees()->createMany($from->assignees()->get()->map->only('user_uuid'));
    }
}
