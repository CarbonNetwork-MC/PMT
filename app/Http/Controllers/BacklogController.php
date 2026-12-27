<?php

namespace App\Http\Controllers;

use App\Http\Resources\BacklogCardResource;
use App\Http\Resources\BacklogResource;
use App\Models\BacklogCard;
use Illuminate\Http\Request;

class BacklogController extends Controller
{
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
        $card = BacklogCard::query()
            ->whereRelation('backlog', 'project_uuid', $request->user()->uuid)
            ->with([
                'assignees.user',
                'tasks' => fn ($query) => $query->orderBy('task_index'),
                'tasks.assignees.user',
            ])
            ->withTaskCounts()
            ->findOrFail($id);

        return new BacklogCardResource($card);
    }
}
