<?php

namespace App\Actions;

use App\Helpers\ActivityLog;
use App\Models\Backlog;
use App\Models\Card;
use App\Models\Sprint;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Completes a sprint, used by both the sprint page and the API.
 */
class CompleteSprint
{
    public function __construct(private MoveCard $moveCard) {}

    /**
     * Cards that are not in a 'done' column.
     */
    public static function incompleteCards(Sprint $sprint): HasMany {
        return $sprint->cards()->whereRelation('column', 'column_type', '!=', 'done');
    }

    /**
     * @param Backlog|Sprint|null $target Where the incomplete cards go, required when there are any.
     */
    public function handle(Sprint $sprint, Backlog|Sprint|null $target): void {
        DB::transaction(function () use ($sprint, $target) {
            $cards = self::incompleteCards($sprint)->orderBy('card_index')->orderBy('id')->get();

            if ($cards->isNotEmpty() && !$target) {
                throw new LogicException('A sprint with incomplete cards needs a target to move them to.');
            }

            $cards->each(fn (Card $card) => $target instanceof Sprint
                ? $this->moveCard->cardToSprint($card, $target, $card->column_id, 'bottom')
                : $this->moveCard->cardToBacklog($card, $target, 'bottom'));

            $sprint->update(['status' => 'completed']);

            ActivityLog::write($sprint->project, 'update', 'sprints', $sprint->only(['name', 'start_date', 'end_date', 'status']), 'logs.sprints.status_changed', [
                'sprint' => $sprint->name,
                'status' => $sprint->status,
            ], ['sprint_uuid' => $sprint->uuid]);
        });
    }
}
