<?php

namespace App\Http\Controllers;

use App\Http\Resources\BacklogResource;
use App\Http\Resources\ColumnResource;
use App\Http\Resources\LogResource;
use App\Http\Resources\ProjectMemberResource;
use App\Http\Resources\ProjectResource;
use App\Http\Resources\SprintResource;
use App\Models\Card;
use App\Models\Sprint;
use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class ProjectController extends Controller
{
    public function getProject(Request $request) {
        return new ProjectResource($request->user()->load('owner'));
    }

    /**
     * Everything an agent needs to get started, in one call.
     */
    public function getContext(Request $request) {
        $project = $request->user()->load('owner');

        return response()->json([
            'data' => [
                'project' => new ProjectResource($project),
                'members' => ProjectMemberResource::collection($project->members()->with(['user', 'role'])->get()),
                'columns' => ColumnResource::collection($project->columns()->orderBy('position')->get()),
                'active_sprints' => SprintResource::collection(
                    $project->sprints()
                        ->where('is_archived', false)
                        ->where('status', 'active')
                        ->withCount('cards')
                        ->orderBy('start_date')
                        ->get()
                ),
                'backlogs' => BacklogResource::collection($project->backlogs()->withCount('cards')->orderBy('created_at')->get()),
                'allowed_values' => [
                    'sprint_status' => Sprint::STATUSES,
                    'task_status' => Task::STATUSES,
                    'approval_status' => Card::APPROVAL_STATUSES,
                ],
                'token_abilities' => $project->currentAccessToken()->abilities,
            ],
        ]);
    }

    public function getActivity(Request $request) {
        $filters = $request->validate([
            'since' => 'date',
            'per_page' => 'integer|between:1,100',
        ]);

        $logs = $request->user()->logs()
            ->with('user')
            ->when($filters['since'] ?? null, fn ($query, $since) => $query->where(
                'created_at', '>=', Carbon::parse($since)->setTimezone(config('app.timezone'))
            ))
            ->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 50)
            ->withQueryString();

        return LogResource::collection($logs);
    }
}
