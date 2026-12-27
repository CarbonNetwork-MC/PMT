<?php

namespace App\Http\Controllers;

use App\Http\Resources\ColumnResource;
use App\Http\Resources\SprintResource;
use App\Models\Sprint;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SprintController extends Controller
{
    public function getSprints(Request $request) {
        $filters = $request->validate([
            'status' => [Rule::in(Sprint::STATUSES)],
            'archived' => 'in:true,false,1,0',
        ]);

        $sprints = $request->user()->sprints()
            ->where('is_archived', $request->boolean('archived'))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->withCount('cards')
            ->orderBy('start_date')
            ->get();

        return SprintResource::collection($sprints);
    }

    public function getBoard(Request $request, string $uuid) {
        $project = $request->user();
        $sprint = $project->sprints()->findOrFail($uuid);

        $columns = $project->columns()
            ->with(['cards' => fn ($query) => $query
                ->where('sprint_uuid', $sprint->uuid)
                ->with('assignees.user')
                ->withTaskCounts()
                ->orderBy('card_index'),
            ])
            ->orderBy('position')
            ->get();

        return response()->json([
            'data' => [
                'sprint' => new SprintResource($sprint),
                'columns' => ColumnResource::collection($columns),
            ],
        ]);
    }
}
