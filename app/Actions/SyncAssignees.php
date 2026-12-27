<?php

namespace App\Actions;

use App\Helpers\ActivityLog;
use App\Models\Card;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SyncAssignees
{
    /**
     * Make the given users the only assignees, only the differences are changed and logged.
     */
    public function handle(Card|Task $item, array $userUuids): void {
        DB::transaction(function () use ($item, $userUuids) {
            $current = $item->assignees()->pluck('user_uuid')->all();
            $removed = array_diff($current, $userUuids);
            $added = array_diff($userUuids, $current);

            $item->assignees()->whereIn('user_uuid', $removed)->delete();
            $item->assignees()->createMany(array_map(fn ($uuid) => ['user_uuid' => $uuid], $added));

            $names = User::whereIn('uuid', [...$added, ...$removed])->pluck('name', 'uuid');
            foreach ($added as $uuid) $this->log($item, 'create', 'added', $uuid, $names[$uuid]);
            foreach ($removed as $uuid) $this->log($item, 'delete', 'removed', $uuid, $names[$uuid]);
        });
    }

    private function log(Card|Task $item, string $action, string $change, string $userUuid, string $userName): void {
        $isTask = $item instanceof Task;
        $card = $isTask ? $item->card : $item;
        $type = $isTask ? 'task' : 'card';

        ActivityLog::write($card->sprint->project, $action, "{$type}_assignees", ['user_uuid' => $userUuid], "logs.board.{$type}_assignee_{$change}", [
            'user' => $userName,
            $type => $isTask ? $item->description : $item->title,
            'sprint' => $card->sprint->name,
        ], [
            'sprint_uuid' => $card->sprint_uuid,
            'card_id' => $card->id,
            'task_id' => $isTask ? $item->id : null,
        ]);
    }
}
