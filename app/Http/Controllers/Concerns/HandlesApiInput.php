<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Project;
use App\Models\Sprint;
use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

trait HandlesApiInput
{
    /**
     * Validate the body and refuse unknown fields, so a client never thinks an ignored field was saved.
     */
    protected function validateBody(Request $request, array $rules): array {
        $data = $request->validate($rules);

        $unknown = array_diff(array_keys($request->all()), array_keys($rules));
        if ($unknown) {
            throw ValidationException::withMessages(
                array_fill_keys($unknown, 'This field is not supported by this endpoint.')
            );
        }

        return $this->normalizeDeadline($data);
    }

    /**
     * Store deadlines in the timezone of the app, whatever timezone the client used.
     */
    protected function normalizeDeadline(array $data): array {
        if (isset($data['deadline'])) {
            $data['deadline'] = Carbon::parse($data['deadline'])->setTimezone(config('app.timezone'))->toDateTimeString();
        }

        return $data;
    }

    // The database column is a timestamp, which ends in January 2038
    protected function deadlineRules(): array {
        return ['nullable', 'date', 'after:1971-01-01', 'before:2038-01-01'];
    }

    protected function newTaskRules(bool $required = false): array {
        return [
            'tasks' => [$required ? 'required' : 'sometimes', 'array', 'list', 'max:50'],
            'tasks.*' => ['array:description,status,deadline,estimated_time'],
            'tasks.*.description' => ['required', 'string', 'max:10000'],
            'tasks.*.status' => ['sometimes', Rule::in(Task::STATUSES)],
            'tasks.*.deadline' => $this->deadlineRules(),
            'tasks.*.estimated_time' => ['nullable', 'integer', 'between:0,1000000'],
        ];
    }

    // Only the owner and members of the project can be assigned
    protected function assigneeRules(Project $project): array {
        $people = $project->members()->pluck('user_uuid')->push($project->owner_uuid)->all();

        return [
            'user_uuids' => ['present', 'array', 'list'],
            'user_uuids.*' => ['uuid', 'distinct', Rule::in($people)],
        ];
    }

    protected function inProject(Project $project, string $table, string $column) {
        return Rule::exists($table, $column)->where('project_uuid', $project->uuid);
    }

    protected function abortIfArchived(Sprint $sprint): void {
        abort_if($sprint->is_archived, 409, 'This sprint is archived and cannot be changed.');
    }

    protected function firstColumnId(Project $project): int {
        return $project->columns()->orderBy('position')->value('id')
            ?? abort(409, 'This project has no columns.');
    }
}
