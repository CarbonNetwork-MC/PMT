<?php

namespace App\Livewire\Projects\Sprints;

use App\Actions\CompleteSprint;
use App\Helpers\CheckIfUserIsAdmin;
use App\Helpers\CheckProjectPermissions;
use App\Livewire\Concerns\AuthorizesProject;
use App\Models\Log;
use App\Models\Project;
use App\Models\Sprint;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Masmerise\Toaster\Toaster;

class Overview extends Component
{
    use AuthorizesProject;

    public $project;
    public $sprints;

    public $sprintCount;
    public $activeSprints;
    public $completedSprints;
    public $archivedSprints;
    public $statuses = [
        ['value' => 'planned', 'disabled' => false],
        ['value' => 'active', 'disabled' => false],
        ['value' => 'completed', 'disabled' => true],
    ];

    public $name;
    public $start_date;
    public $end_date;
    public $status;

    public $isProjectAdminOrOwner = false;
    public $isAppAdmin = false;

    public $editingSprint;
    public $deletingSprint;

    public $sprintToComplete;
    public $incompleteTasks;
    public $completeSprintAction;

    public $entityUuid;
    public $entities;
    
    public $showCompleteSprintModal = false;

    public $showEditModal = false;
    public $showDeleteModal = false;

    public function mount($uuid) {
        $this->project = Project::where('uuid', $uuid)->firstOrFail();
        $this->sprints = $this->project->sprints()->where('is_archived', false)->orderBy('created_at')->get();

        $this->sprintCount = $this->sprints->count();
        $this->activeSprints = $this->sprints->where('status', 'active')->where('is_archived', false)->count();
        $this->completedSprints = $this->sprints->where('status', 'completed')->where('is_archived', false)->count();
        $this->archivedSprints = $this->project->sprints()->where('is_archived', true)->count();

        $this->isProjectAdminOrOwner = CheckProjectPermissions::isProjectAdminOrOwner(auth()->user(), $this->project);
        $this->isAppAdmin = auth()->user()->can('manage-projects');

        $this->entities = $this->project->backlogs()->get();
        $this->entityUuid = $this->entities->first()?->uuid;
        $this->completeSprintAction = 'backlog';
    }

    public function updated($key, $value) {
        if ($key === 'completeSprintAction') {
            if ($value === 'sprint') {
                $this->entities = $this->project->sprints()->where('is_archived', false)->where('status', '!=', 'completed')->where('uuid', '!=', $this->sprintToComplete?->uuid)->get();
            } else {
                $this->entities = $this->project->backlogs()->get();
            }

            $this->entityUuid = $this->entities->first()?->uuid;
        }
    }

    private function updateCounts() {
        $this->sprintCount = $this->sprints->count();
        $this->activeSprints = $this->sprints->where('status', 'active')->where('is_archived', false)->count();
        $this->completedSprints = $this->sprints->where('status', 'completed')->where('is_archived', false)->count();
        $this->archivedSprints = $this->project->sprints()->where('is_archived', true)->count();
    }

    public function editSprint($uuid) {
        if (!$this->allowManagerOrAppAdmin()) return;

        $this->editingSprint = $this->sprints->where('uuid', $uuid)->firstOrFail();
        $this->name = $this->editingSprint->name;
        $this->start_date = $this->editingSprint->start_date?->format('Y-m-d');
        $this->end_date = $this->editingSprint->end_date?->format('Y-m-d');
        $this->status = $this->editingSprint->status;
        $this->showEditModal = true;
    }

    public function updateSprint() {
        if (!$this->allowManagerOrAppAdmin()) return;

        // Completing a sprint also moves its cards, so that only goes through completeSprint
        if ($this->status !== $this->editingSprint->status && !$this->allowIf(in_array($this->status, ['planned', 'active'], true))) return;

        $this->editingSprint->update([
            'name' => $this->name,
            'start_date' => $this->start_date,
            'end_date' => $this->end_date,
            'status' => $this->status,
        ]);

        $this->sprints = $this->project->sprints()->where('is_archived', false)->orderBy('created_at')->get();
        $this->updateCounts();
        $this->showEditModal = false;

        Log::create([
            'user_uuid' => auth()->user()->uuid,
            'project_uuid' => $this->project->uuid,
            'sprint_uuid' => $this->editingSprint->uuid,
            'action' => 'update',
            'table' => 'sprints',
            'data' => json_encode([
                'name' => $this->editingSprint->name,
                'start_date' => $this->editingSprint->start_date,
                'end_date' => $this->editingSprint->end_date,
                'status' => $this->editingSprint->status,
            ]),
            'description' => __('logs.sprints.updated', ['sprint' => $this->editingSprint->name]),
            'environment' => app()->environment(),
            'by_admin' => CheckIfUserIsAdmin::check(Auth::user(), $this->project->uuid)
        ]);

        Toaster::success(__('sprints.toast.sprint-updated'));
    }

    public function deleteSprint($uuid) {
        if (!$this->allowManagerOrAppAdmin()) return;

        $this->deletingSprint = $this->sprints->where('uuid', $uuid)->firstOrFail();
        $this->showDeleteModal = true;
    }

    public function destroySprint() {
        if (!$this->allowManagerOrAppAdmin()) return;

        $sprintName = $this->deletingSprint->name;

        $this->deletingSprint->delete();

        $this->sprints = $this->project->sprints()->where('is_archived', false)->orderBy('created_at')->get();
        $this->updateCounts();
        $this->showDeleteModal = false;

        Log::create([
            'user_uuid' => auth()->user()->uuid,
            'project_uuid' => $this->project->uuid,
            'sprint_uuid' => $this->deletingSprint->uuid,
            'action' => 'delete',
            'table' => 'sprints',
            'data' => json_encode([
                'name' => $this->deletingSprint->name,
                'start_date' => $this->deletingSprint->start_date,
                'end_date' => $this->deletingSprint->end_date,
                'status' => $this->deletingSprint->status,
            ]),
            'description' => __('logs.sprints.deleted', [
                'sprint' => $sprintName
            ]),
            'environment' => app()->environment(),
            'by_admin' => CheckIfUserIsAdmin::check(Auth::user(), $this->project->uuid)
        ]);

        Toaster::success(__('sprints.toast.sprint-deleted'));
    }

    public function startSprint($uuid) {
        if (!$this->allowManagerOrAppAdmin()) return;

        $sprint = $this->sprints->where('uuid', $uuid)->firstOrFail();
        if (!$this->allowIf($sprint->status === 'planned')) return;
        $sprint->update(['status' => 'active']);

        $this->sprints = $this->project->sprints()->where('is_archived', false)->orderBy('created_at')->get();
        $this->updateCounts();

        Log::create([
            'user_uuid' => auth()->user()->uuid,
            'project_uuid' => $this->project->uuid,
            'sprint_uuid' => $sprint->uuid,
            'action' => 'update',
            'table' => 'sprints',
            'data' => json_encode([
                'name' => $sprint->name,
                'start_date' => $sprint->start_date,
                'end_date' => $sprint->end_date,
                'status' => $sprint->status,
            ]),
            'description' => __('logs.sprints.status_changed', ['sprint' => $sprint->name, 'status' => $sprint->status]),
            'environment' => app()->environment(),
            'by_admin' => CheckIfUserIsAdmin::check(Auth::user(), $this->project->uuid)
        ]);

        Toaster::success(__('sprints.toast.start_sprint', ['name' => $sprint->name]));
    }

    public function completeSprint($uuid) {
        if (!$this->allowManagerOrAppAdmin()) return;

        $sprint = $this->sprints->where('uuid', $uuid)->firstOrFail();
        if (!$this->allowIf($sprint->status === 'active')) return;

        $incompleteTasks = CompleteSprint::incompleteCards($sprint)->get();

        // Always overwrite, a cancelled attempt for another sprint can have left its cards here
        $this->incompleteTasks = $incompleteTasks->isNotEmpty() ? $incompleteTasks : null;
        $this->sprintToComplete = $sprint;
        $this->showCompleteSprintModal = true;
    }

    public function confirmCompleteSprint(CompleteSprint $completeSprint) {
        if (!$this->allowManagerOrAppAdmin()) return;

        $sprint = $this->sprintToComplete;
        if (!$this->allowIf($sprint?->status === 'active')) return;

        $target = $this->completeSprintAction === 'sprint'
            ? $this->project->sprints()->where('is_archived', false)->where('uuid', '!=', $sprint->uuid)->find($this->entityUuid)
            : $this->project->backlogs()->find($this->entityUuid);

        if ($target instanceof Sprint && $target->status === 'completed') {
            Toaster::error(__('sprints.toast.sprint-completed-error', ['name' => $target->name]));
            return;
        }

        if (!$target && CompleteSprint::incompleteCards($sprint)->exists()) {
            Toaster::error(__('sprints.toast.no_target_for_incomplete_cards'));
            return;
        }

        $completeSprint->handle($sprint, $target);

        $this->sprints = $this->project->sprints()
            ->where('is_archived', false)
            ->orderBy('created_at')
            ->get();

        $this->updateCounts();

        $this->showCompleteSprintModal = false;

        Toaster::success(__('sprints.toast.complete_sprint', [
            'name' => $sprint->name
        ]));
    }

    public function archiveSprint($uuid) {
        if (!$this->allowManagerOrAppAdmin()) return;

        $sprint = $this->sprints->where('uuid', $uuid)->firstOrFail();
        if (!$this->allowIf($sprint->status === 'completed')) return;
        $sprint->update([
            'is_archived' => true,
            'archived_at' => now(),
            'archived_by' => auth()->user()->uuid,
        ]);

        $this->sprints = $this->project->sprints()->where('is_archived', false)->orderBy('created_at')->get();
        $this->updateCounts();

        Log::create([
            'user_uuid' => auth()->user()->uuid,
            'project_uuid' => $this->project->uuid,
            'sprint_uuid' => $sprint->uuid,
            'action' => 'update',
            'table' => 'sprints',
            'data' => json_encode([
                'name' => $sprint->name,
                'start_date' => $sprint->start_date,
                'end_date' => $sprint->end_date,
                'status' => $sprint->status,
            ]),
            'description' => __('logs.sprints.archived', [
                'sprint' => $sprint->name
            ]),
            'environment' => app()->environment(),
            'by_admin' => CheckIfUserIsAdmin::check(Auth::user(), $this->project->uuid)
        ]);

        Toaster::success(__('sprints.toast.archive_sprint', ['name' => $sprint->name]));
    }
    
    public function render()
    {
        return view('livewire.projects.sprints.overview');
    }
}
