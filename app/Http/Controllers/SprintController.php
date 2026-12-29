<?php

namespace App\Http\Controllers;

use App\Actions\CompleteSprint;
use App\Helpers\ActivityLog;
use App\Http\Controllers\Concerns\HandlesApiInput;
use App\Http\Resources\ColumnResource;
use App\Http\Resources\SprintResource;
use App\Models\Sprint;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SprintController extends Controller
{
    use HandlesApiInput;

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

    public function createSprint(Request $request) {
        $project = $request->user();
        $data = $this->validateSprint($request, 'required');

        $sprint = DB::transaction(function () use ($project, $data) {
            $sprint = $project->sprints()->create([...$data, 'uuid' => (string) Str::uuid(), 'status' => 'planned']);
            $this->log($sprint, 'create', 'created');

            return $sprint;
        });

        return $this->sprintResource($sprint)->response()->setStatusCode(201);
    }

    public function updateSprint(Request $request, string $uuid) {
        $sprint = $request->user()->sprints()->findOrFail($uuid);
        $this->abortIfArchived($sprint);
        $data = $this->validateSprint($request, 'sometimes', $sprint);

        DB::transaction(function () use ($sprint, $data) {
            $sprint->update($data);
            if ($sprint->wasChanged()) $this->log($sprint, 'update', 'updated');
        });

        return $this->sprintResource($sprint);
    }

    public function startSprint(Request $request, string $uuid) {
        $sprint = $this->sprintWithStatus($request, $uuid, 'planned');

        DB::transaction(function () use ($sprint) {
            $sprint->update(['status' => 'active']);
            $this->log($sprint, 'update', 'status_changed');
        });

        return $this->sprintResource($sprint);
    }

    /**
     * The body says where the incomplete cards go: to a backlog or to another sprint.
     */
    public function completeSprint(Request $request, CompleteSprint $completeSprint, string $uuid) {
        $project = $request->user();
        $sprint = $this->sprintWithStatus($request, $uuid, 'active');

        $data = $this->validateBody($request, [
            'backlog_uuid' => ['sometimes', 'prohibits:sprint_uuid', 'uuid', $this->inProject($project, 'backlogs', 'uuid')],
            'sprint_uuid' => ['sometimes', 'uuid', Rule::notIn([$sprint->uuid]), $this->inProject($project, 'sprints', 'uuid')
                ->where('is_archived', 0)
                ->whereNot('status', 'completed')],
        ]);

        $target = match (true) {
            isset($data['backlog_uuid']) => $project->backlogs()->findOrFail($data['backlog_uuid']),
            isset($data['sprint_uuid']) => $project->sprints()->findOrFail($data['sprint_uuid']),
            default => null,
        };

        $incomplete = CompleteSprint::incompleteCards($sprint)->count();
        if ($incomplete && !$target) {
            throw ValidationException::withMessages([
                'backlog_uuid' => "This sprint has {$incomplete} incomplete card(s), send a backlog_uuid or sprint_uuid to move them to.",
            ]);
        }

        $completeSprint->handle($sprint, $target);

        return $this->sprintResource($sprint);
    }

    public function archiveSprint(Request $request, string $uuid) {
        $sprint = $this->sprintWithStatus($request, $uuid, 'completed');

        DB::transaction(function () use ($request, $sprint) {
            $sprint->update([
                'is_archived' => true,
                'archived_at' => now(),
                'archived_by' => $request->user()->currentAccessToken()->created_by,
            ]);
            $this->log($sprint, 'update', 'archived');
        });

        return $this->sprintResource($sprint);
    }

    // Sprints go from planned to active to completed, and only then to the archive
    private function sprintWithStatus(Request $request, string $uuid, string $status): Sprint {
        $sprint = $request->user()->sprints()->findOrFail($uuid);
        $this->abortIfArchived($sprint);
        abort_unless($sprint->status === $status, 409, "This sprint is {$sprint->status}, but has to be {$status} for this action.");

        return $sprint;
    }

    private function validateSprint(Request $request, string $presence, ?Sprint $sprint = null): array {
        $dateRules = [$presence, 'required', 'date_format:Y-m-d', 'after:1971-01-01', 'before:2038-01-01'];
        $data = $this->validateBody($request, [
            'name' => [$presence, 'required', 'string', 'max:255'],
            'start_date' => $dateRules,
            'end_date' => $dateRules,
        ]);

        foreach (['start_date', 'end_date'] as $field) {
            if (isset($data[$field])) $data[$field] = Carbon::parse($data[$field]);
        }

        // Also compare with the saved date when only one of the two is sent
        if (($data['end_date'] ?? $sprint->end_date)->lt($data['start_date'] ?? $sprint->start_date)) {
            throw ValidationException::withMessages(['end_date' => 'The end date must be on or after the start date.']);
        }

        return $data;
    }

    private function log(Sprint $sprint, string $action, string $description): void {
        ActivityLog::write($sprint->project, $action, 'sprints', $sprint->only(['name', 'start_date', 'end_date', 'status']), "logs.sprints.{$description}", [
            'sprint' => $sprint->name,
            'status' => $sprint->status,
        ], ['sprint_uuid' => $sprint->uuid]);
    }

    private function sprintResource(Sprint $sprint): SprintResource {
        return new SprintResource($sprint->fresh()->loadCount('cards'));
    }
}
