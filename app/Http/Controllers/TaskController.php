<?php

namespace App\Http\Controllers;

use App\Actions\SyncAssignees;
use App\Helpers\ActivityLog;
use App\Http\Controllers\Concerns\HandlesApiInput;
use App\Http\Resources\TaskResource;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TaskController extends Controller
{
    use HandlesApiInput;

    /**
     * Times are in minutes.
     */
    public function updateTask(Request $request, int $id) {
        $project = $request->user();
        $task = $this->writableTask($project, $id);

        $data = $this->validateBody($request, [
            'description' => ['sometimes', 'required', 'string', 'max:10000'],
            'status' => ['sometimes', 'required', Rule::in(Task::STATUSES)],
            'deadline' => $this->deadlineRules(),
            'estimated_time' => ['nullable', 'integer', 'between:0,1000000'],
            'actual_time' => ['nullable', 'integer', 'between:0,1000000'],
        ]);

        DB::transaction(function () use ($project, $task, $data) {
            $old = $task->only(['description', 'status']);
            $task->fill($data);

            // A task with a new status goes to the bottom of that list
            if ($task->isDirty('status')) {
                $task->task_index = (Task::where('card_id', $task->card_id)->where('status', $task->status)->max('task_index') ?? -1) + 1;
            }
            $task->save();

            foreach (array_intersect_key($task->getChanges(), $data) as $field => $value) {
                $description = match ($field) {
                    'description' => 'task_title_updated',
                    'status' => 'task_order_updated',
                    default => "task_{$field}_" . ($value === null ? 'cleared' : 'updated'),
                };

                ActivityLog::write($project, 'update', 'tasks', [$field => $value], "logs.board.{$description}", [
                    'task' => $task->description,
                    'title' => $old['description'],
                    'newTitle' => $task->description,
                    'from' => $old['status'],
                    'to' => $task->status,
                    'card' => $task->card->title,
                    'sprint' => $task->card->sprint->name,
                    ...(in_array($field, ['deadline', 'estimated_time', 'actual_time']) ? [$field => $value] : []),
                ], [
                    'sprint_uuid' => $task->card->sprint_uuid,
                    'card_id' => $task->card_id,
                    'task_id' => $task->id,
                ]);
            }
        });

        return new TaskResource($task->fresh('assignees.user'));
    }

    public function setAssignees(Request $request, SyncAssignees $syncAssignees, int $id) {
        $project = $request->user();
        $task = $this->writableTask($project, $id);
        $data = $this->validateBody($request, $this->assigneeRules($project));

        $syncAssignees->handle($task, $data['user_uuids']);

        return new TaskResource($task->fresh('assignees.user'));
    }

    public function deleteTask(Request $request, int $id) {
        $project = $request->user();
        $task = $this->writableTask($project, $id);

        DB::transaction(function () use ($project, $task) {
            ActivityLog::write($project, 'delete', 'tasks', $task->attributesToArray(), 'logs.board.task_deleted', [
                'task' => $task->description,
                'card' => $task->card->title,
                'sprint' => $task->card->sprint->name,
            ], [
                'sprint_uuid' => $task->card->sprint_uuid,
                'card_id' => $task->card_id,
                'task_id' => $task->id,
            ]);

            $task->delete();
        });

        return response()->noContent();
    }

    private function writableTask(Project $project, int $id): Task {
        $task = Task::query()
            ->whereRelation('card.sprint', 'project_uuid', $project->uuid)
            ->with('card.sprint')
            ->findOrFail($id);
        $this->abortIfArchived($task->card->sprint);

        return $task;
    }
}
