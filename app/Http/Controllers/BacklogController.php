<?php

namespace App\Http\Controllers;

use App\Actions\MoveCard;
use App\Helpers\ActivityLog;
use App\Http\Controllers\Concerns\HandlesApiInput;
use App\Http\Resources\BacklogCardResource;
use App\Http\Resources\BacklogResource;
use App\Http\Resources\CardResource;
use App\Models\BacklogCard;
use App\Models\Card;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BacklogController extends Controller
{
    use HandlesApiInput;

    public function getBacklogs(Request $request) {
        return BacklogResource::collection(
            $request->user()->backlogs()->withCount('cards')->orderBy('created_at')->get()
        );
    }

    public function getBacklogCards(Request $request, string $uuid) {
        $filters = $request->validate([
            'per_page' => 'integer|between:1,100',
        ]);

        $cards = $request->user()->backlogs()->findOrFail($uuid)->cards()
            ->with('assignees.user')
            ->withTaskCounts()
            ->orderBy('card_index')
            ->orderBy('id')
            ->paginate($filters['per_page'] ?? 50)
            ->withQueryString();

        return BacklogCardResource::collection($cards);
    }

    public function getBacklogCard(Request $request, int $id) {
        return $this->cardResource($request->user(), $id);
    }

    public function createBacklogCard(Request $request, string $uuid) {
        $project = $request->user();
        $backlog = $project->backlogs()->findOrFail($uuid);

        // Backlog tasks have no deadline or estimated time
        $data = $this->validateBody($request, [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'],
            'tasks' => ['sometimes', 'array', 'list', 'max:50'],
            'tasks.*' => ['array:description,status'],
            'tasks.*.description' => ['required', 'string', 'max:10000'],
            'tasks.*.status' => ['sometimes', Rule::in(Task::STATUSES)],
        ]);

        $card = DB::transaction(function () use ($project, $backlog, $data) {
            $card = $backlog->cards()->create([
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'card_index' => ($backlog->cards()->max('card_index') ?? -1) + 1,
            ]);

            $references = ['backlog_uuid' => $backlog->uuid, 'backlog_card_id' => $card->id];
            $names = ['card' => $card->title, 'backlog' => $backlog->name];
            ActivityLog::write($project, 'create', 'backlog_cards', $card->only(['title', 'description']), 'logs.backlog.card_created', $names, $references);

            foreach ($data['tasks'] ?? [] as $taskData) {
                $taskData += ['status' => 'todo'];
                $task = $card->tasks()->create([
                    ...$taskData,
                    'task_index' => ($card->tasks()->where('status', $taskData['status'])->max('task_index') ?? -1) + 1,
                ]);

                ActivityLog::write($project, 'create', 'backlog_tasks', $taskData, 'logs.backlog.task_created',
                    ['task' => $task->description, ...$names],
                    [...$references, 'backlog_task_id' => $task->id]
                );
            }

            return $card;
        });

        return $this->cardResource($project, $card->id)->response()->setStatusCode(201);
    }

    public function updateBacklogCard(Request $request, int $id) {
        $project = $request->user();
        $card = $this->projectCards($project)->findOrFail($id);

        $data = $this->validateBody($request, [
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'],
        ]);

        DB::transaction(function () use ($project, $card, $data) {
            $oldTitle = $card->title;
            $card->update($data);

            foreach (array_intersect_key($card->getChanges(), $data) as $field => $value) {
                ActivityLog::write($project, 'update', 'backlog_cards', [$field => $value], "logs.backlog.card_updated_{$field}", [
                    'card' => $card->title,
                    'title' => $oldTitle,
                    'newTitle' => $card->title,
                    'backlog' => $card->backlog->name,
                ], ['backlog_uuid' => $card->backlog_uuid, 'backlog_card_id' => $card->id]);
            }
        });

        return $this->cardResource($project, $card->id);
    }

    /**
     * Move to a sprint or another backlog. A card that goes to a sprint gets a new id.
     */
    public function moveBacklogCard(Request $request, MoveCard $moveCard, int $id) {
        $project = $request->user();
        $card = $this->projectCards($project)->findOrFail($id);

        $data = $this->validateBody($request, [
            'sprint_uuid' => ['required_without:backlog_uuid', 'uuid', $this->inProject($project, 'sprints', 'uuid')],
            'column_id' => ['sometimes', 'integer', $this->inProject($project, 'project_columns', 'id')],
            'backlog_uuid' => ['sometimes', 'prohibits:sprint_uuid,column_id', 'uuid', $this->inProject($project, 'backlogs', 'uuid')],
            'position' => ['sometimes', Rule::in(['top', 'bottom'])],
        ]);
        $position = $data['position'] ?? 'bottom';

        if (isset($data['backlog_uuid'])) {
            $moveCard->backlogCardToBacklog($card, $project->backlogs()->findOrFail($data['backlog_uuid']), $position);

            return $this->cardResource($project, $card->id);
        }

        abort_unless($project->tokenCan('cards:write'), 403, 'Moving a card to a sprint also requires the cards:write ability.');

        $sprint = $project->sprints()->findOrFail($data['sprint_uuid']);
        $this->abortIfArchived($sprint);
        $sprintCard = $moveCard->backlogCardToSprint($card, $sprint, $data['column_id'] ?? $this->firstColumnId($project), $position);

        return (new CardResource(
            Card::with(['column', 'tasks.assignees.user', 'assignees.user'])->withTaskCounts()->findOrFail($sprintCard->id)
        ))->response()->setStatusCode(201);
    }

    private function cardResource(Project $project, int $id): BacklogCardResource {
        return new BacklogCardResource($this->projectCards($project)
            ->with([
                'assignees.user',
                'tasks' => fn ($query) => $query->orderBy('task_index'),
                'tasks.assignees.user',
            ])
            ->withTaskCounts()
            ->findOrFail($id));
    }

    private function projectCards(Project $project) {
        return BacklogCard::query()->whereRelation('backlog', 'project_uuid', $project->uuid);
    }
}
