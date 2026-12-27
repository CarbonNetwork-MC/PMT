<?php

namespace App\Http\Controllers;

use App\Actions\MoveCard;
use App\Actions\SyncAssignees;
use App\Helpers\ActivityLog;
use App\Http\Controllers\Concerns\HandlesApiInput;
use App\Http\Resources\BacklogCardResource;
use App\Http\Resources\CardResource;
use App\Models\BacklogCard;
use App\Models\Card;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CardController extends Controller
{
    use HandlesApiInput;

    /**
     * Cards in archived sprints are only returned when that sprint is requested.
     */
    public function getCards(Request $request) {
        $filters = $request->validate([
            'sprint' => 'uuid',
            'column_type' => [Rule::in(Task::STATUSES)],
            'assignee' => 'uuid',
            'q' => 'string|max:255',
            'per_page' => 'integer|between:1,100',
        ]);

        $cards = $this->projectCards($request->user())
            ->when(
                $filters['sprint'] ?? null,
                fn ($query, $sprint) => $query->where('sprint_uuid', $sprint),
                fn ($query) => $query->whereRelation('sprint', 'is_archived', false)
            )
            ->when($filters['column_type'] ?? null, fn ($query, $type) => $query->whereRelation('column', 'column_type', $type))
            ->when($filters['assignee'] ?? null, fn ($query, $user) => $query->whereRelation('assignees', 'user_uuid', $user))
            ->when($filters['q'] ?? null, fn ($query, $q) => $query->where(fn ($query) => $query
                ->where('title', 'like', "%{$q}%")
                ->orWhere('description', 'like', "%{$q}%")
            ))
            ->with(['column', 'assignees.user'])
            ->withTaskCounts()
            ->orderBy('id')
            ->paginate($filters['per_page'] ?? 50)
            ->withQueryString();

        return CardResource::collection($cards);
    }

    public function getCard(Request $request, int $id) {
        return $this->cardResource($request->user(), $id);
    }

    public function createCard(Request $request, string $uuid) {
        $project = $request->user();
        $sprint = $project->sprints()->findOrFail($uuid);
        $this->abortIfArchived($sprint);

        $data = $this->validateBody($request, [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'],
            'column_id' => ['sometimes', 'integer', $this->inProject($project, 'project_columns', 'id')],
            'deadline' => $this->deadlineRules(),
            ...$this->newTaskRules(),
        ]);
        $columnId = $data['column_id'] ?? $this->firstColumnId($project);

        $card = DB::transaction(function () use ($project, $sprint, $data, $columnId) {
            $card = $sprint->cards()->create([
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'deadline' => $data['deadline'] ?? null,
                'column_id' => $columnId,
                'card_index' => ($sprint->cards()->where('column_id', $columnId)->max('card_index') ?? -1) + 1,
            ]);

            ActivityLog::write($project, 'create', 'cards', $card->only(['title', 'column_id', 'sprint_uuid']), 'logs.board.card_created', [
                'card' => $card->title,
                'column' => $card->column->name,
                'sprint' => $sprint->name,
            ], $this->references($card));

            $this->createTasks($project, $card, $data['tasks'] ?? []);

            return $card;
        });

        return $this->cardResource($project, $card->id)->response()->setStatusCode(201);
    }

    public function updateCard(Request $request, int $id) {
        $project = $request->user();
        $card = $this->writableCard($project, $id);

        $data = $this->validateBody($request, [
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'],
            'deadline' => $this->deadlineRules(),
        ]);

        DB::transaction(function () use ($project, $card, $data) {
            $oldTitle = $card->title;
            $card->update($data);

            foreach (array_intersect_key($card->getChanges(), $data) as $field => $value) {
                $description = match ($field) {
                    'title' => 'card_updated_title',
                    'description' => 'card_updated_description',
                    'deadline' => $value ? 'card_deadline_updated' : 'card_deadline_cleared',
                };

                ActivityLog::write($project, 'update', 'cards', [$field => $value], "logs.board.{$description}", [
                    'card' => $card->title,
                    'title' => $oldTitle,
                    'newTitle' => $card->title,
                    'deadline' => $value,
                    'sprint' => $card->sprint->name,
                ], $this->references($card));
            }
        });

        return $this->cardResource($project, $card->id);
    }

    /**
     * Move to another column or sprint, or to a backlog. A card that goes to a backlog gets a new id.
     */
    public function moveCard(Request $request, MoveCard $moveCard, int $id) {
        $project = $request->user();
        $card = $this->writableCard($project, $id);

        $data = $this->validateBody($request, [
            'sprint_uuid' => ['sometimes', 'uuid', $this->inProject($project, 'sprints', 'uuid')],
            'column_id' => ['sometimes', 'integer', $this->inProject($project, 'project_columns', 'id')],
            'backlog_uuid' => ['required_without_all:sprint_uuid,column_id', 'prohibits:sprint_uuid,column_id', 'uuid', $this->inProject($project, 'backlogs', 'uuid')],
            'position' => ['sometimes', Rule::in(['top', 'bottom'])],
        ]);
        $position = $data['position'] ?? 'bottom';

        if (isset($data['backlog_uuid'])) {
            abort_unless($project->tokenCan('backlog:write'), 403, 'Moving a card to a backlog also requires the backlog:write ability.');

            $backlogCard = $moveCard->cardToBacklog($card, $project->backlogs()->findOrFail($data['backlog_uuid']), $position);

            return (new BacklogCardResource(
                BacklogCard::with(['tasks.assignees.user', 'assignees.user'])->withTaskCounts()->findOrFail($backlogCard->id)
            ))->response()->setStatusCode(201);
        }

        $sprint = $project->sprints()->findOrFail($data['sprint_uuid'] ?? $card->sprint_uuid);
        $this->abortIfArchived($sprint);
        $moveCard->cardToSprint($card, $sprint, $data['column_id'] ?? $card->column_id, $position);

        return $this->cardResource($project, $card->id);
    }

    public function addTasks(Request $request, int $id) {
        $project = $request->user();
        $card = $this->writableCard($project, $id);
        $data = $this->validateBody($request, $this->newTaskRules(required: true));

        DB::transaction(fn () => $this->createTasks($project, $card, $data['tasks']));

        return $this->cardResource($project, $card->id)->response()->setStatusCode(201);
    }

    public function setAssignees(Request $request, SyncAssignees $syncAssignees, int $id) {
        $project = $request->user();
        $card = $this->writableCard($project, $id);
        $data = $this->validateBody($request, $this->assigneeRules($project));

        $syncAssignees->handle($card, $data['user_uuids']);

        return $this->cardResource($project, $card->id);
    }

    public function updateApproval(Request $request, int $id) {
        $project = $request->user();
        $card = $this->writableCard($project, $id);
        $data = $this->validateBody($request, [
            'approval_status' => ['required', Rule::in(Card::APPROVAL_STATUSES)],
        ]);

        DB::transaction(function () use ($project, $card, $data) {
            $oldStatus = $card->approval_status;
            $card->update($data);
            if (!$card->wasChanged('approval_status')) return;

            ActivityLog::write($project, 'update', 'cards', $data, 'logs.board.card_approval_status_updated', [
                'card' => $card->title,
                'originalStatus' => $oldStatus,
                'status' => $card->approval_status,
                'sprint' => $card->sprint->name,
            ], $this->references($card));
        });

        return $this->cardResource($project, $card->id);
    }

    public function deleteCard(Request $request, int $id) {
        $project = $request->user();
        $card = $this->writableCard($project, $id);

        DB::transaction(function () use ($project, $card) {
            // Deleting cannot be undone, so keep the content of the card in the log
            ActivityLog::write($project, 'delete', 'cards', $card->load('tasks')->withoutRelation('sprint')->toArray(), 'logs.board.card_deleted', [
                'card' => $card->title,
                'sprint' => $card->sprint->name,
            ], $this->references($card));

            $card->delete();
        });

        return response()->noContent();
    }

    private function createTasks(Project $project, Card $card, array $tasks): void {
        foreach ($tasks as $data) {
            $data = $this->normalizeDeadline($data) + ['status' => 'todo'];
            $task = $card->tasks()->create([
                ...$data,
                'task_index' => ($card->tasks()->where('status', $data['status'])->max('task_index') ?? -1) + 1,
            ]);

            ActivityLog::write($project, 'create', 'tasks', $data, 'logs.board.task_created', [
                'task' => $task->description,
                'card' => $card->title,
                'sprint' => $card->sprint->name,
            ], [...$this->references($card), 'task_id' => $task->id]);
        }
    }

    private function references(Card $card): array {
        return ['sprint_uuid' => $card->sprint_uuid, 'card_id' => $card->id];
    }

    private function writableCard(Project $project, int $id): Card {
        $card = $this->projectCards($project)->with('sprint')->findOrFail($id);
        $this->abortIfArchived($card->sprint);

        return $card;
    }

    private function cardResource(Project $project, int $id): CardResource {
        return new CardResource($this->projectCards($project)
            ->with([
                'column',
                'assignees.user',
                'tasks' => fn ($query) => $query->orderBy('task_index'),
                'tasks.assignees.user',
            ])
            ->withTaskCounts()
            ->findOrFail($id));
    }

    private function projectCards(Project $project) {
        return Card::query()->whereRelation('sprint', 'project_uuid', $project->uuid);
    }
}
