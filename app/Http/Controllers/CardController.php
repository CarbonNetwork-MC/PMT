<?php

namespace App\Http\Controllers;

use App\Http\Resources\CardResource;
use App\Models\Card;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CardController extends Controller
{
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
        $card = $this->projectCards($request->user())
            ->with([
                'column',
                'assignees.user',
                'tasks' => fn ($query) => $query->orderBy('task_index'),
                'tasks.assignees.user',
            ])
            ->withTaskCounts()
            ->findOrFail($id);

        return new CardResource($card);
    }

    private function projectCards(Project $project) {
        return Card::query()->whereRelation('sprint', 'project_uuid', $project->uuid);
    }
}
