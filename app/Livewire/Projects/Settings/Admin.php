<?php

namespace App\Livewire\Projects\Settings;

use App\Helpers\CheckIfUserIsAdmin;
use App\Livewire\Concerns\AuthorizesProject;
use App\Models\Log;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\ProjectRole;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Masmerise\Toaster\Toaster;

class Admin extends Component
{
    use AuthorizesProject;

    public $project;
    public $projectMembers;

    public $newOwnerId;
    public $newOwner;

    public $showChangeOwnerModal = false;
    public $showDeleteProjectModal = false;

    public function mount($uuid) {
        $this->project = Project::where('uuid', $uuid)->firstOrFail();
        $this->projectMembers = ProjectMember::where('project_uuid', $this->project->uuid)
            ->with(['user', 'role'])
            ->orderBy('project_role_id')
            ->join('users', 'project_members.user_uuid', '=', 'users.uuid')
            ->orderBy('users.name')
            ->select('project_members.*')
            ->get();
        
        $this->newOwner = $this->projectMembers->first()?->user;
        $this->newOwnerId = $this->newOwner?->uuid;
    }

    public function updated($key, $value) {
        if ($key === 'newOwnerId') {
            $this->newOwner = $this->project->members()->where('user_uuid', $value)->first()?->user;
        }
    }

    public function changeOwner() {
        if (!$this->allowOwnerOrAppAdmin()) return;

        if (!$this->newOwner) {
            Toaster::error(__('settings.toast.no_other_members'));
            return;
        }

        $this->showChangeOwnerModal = true;
    }

    public function confirmChangeOwner() {
        if (!$this->allowOwnerOrAppAdmin()) return;

        if (!$this->allowIf($this->newOwner && $this->project->members()->where('user_uuid', $this->newOwner->uuid)->exists())) return;

        $oldOwner = $this->project->owner;

        // Update project owner
        $this->project->owner_uuid = $this->newOwner->uuid;
        $this->project->save();

        // Add old owner as project member with admin role
        $adminRole = ProjectRole::where('slug', 'admin')->first();

        ProjectMember::create([
            'project_uuid' => $this->project->uuid,
            'user_uuid' => $oldOwner->uuid,
            'project_role_id' => $adminRole->id,
        ]);

        // Remove new owner from project members
        ProjectMember::where('project_uuid', $this->project->uuid)
            ->where('user_uuid', $this->newOwner->uuid)
            ->delete();

        Log::create([
            'user_uuid' => auth()->user()->uuid,
            'project_uuid' => $this->project->uuid,
            'action' => 'update',
            'table' => 'projects',
            'data' => json_encode([
                'old_owner' => $oldOwner->name,
                'new_owner' => $this->newOwner->name,
            ]),
            'description' => __('logs.project.owner_changed', [
                'oldOwner' => $oldOwner->name,
                'newOwner' => $this->newOwner->name,
            ]),
            'environment' => app()->environment(),
            'by_admin' => CheckIfUserIsAdmin::check(Auth::user(), $this->project->uuid)
        ]);

        return redirect()->route('projects.settings.general.render', ['uuid' => $this->project->uuid])->success(__('settings.toast.owner_changed', ['newOwner' => $this->newOwner->name]));
    }

    public function confirmDeleteProject() {
        if (!$this->allowOwnerOrAppAdmin()) return;

        $this->project->delete();

        return redirect()->route('projects.render')->success(__('settings.toast.project_deleted'));
    }

    public function render()
    {
        return view('livewire.projects.settings.admin');
    }
}
