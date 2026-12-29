<?php

namespace App\Livewire\Concerns;

use App\Helpers\CheckProjectPermissions;
use App\Models\Backlog;
use App\Models\Project;
use App\Models\Sprint;
use Illuminate\Support\Facades\Auth;
use Masmerise\Toaster\Toaster;

/**
 * Permission checks for components that show or change a project.
 *
 * Hiding a button is not enough: every public method of a component can be called from the browser.
 * Public properties such as $isProjectAdminOrOwner can be changed there too, so never use them to decide.
 */
trait AuthorizesProject
{
    /**
     * Components without a $project property return the project of their card, task or sprint here.
     */
    protected function authorizedProject(): Project {
        return $this->project;
    }

    /**
     * Runs before every action. The route middleware only runs when the page is opened,
     * so without this someone who was removed from the project could continue on an open page.
     */
    public function hydrateAuthorizesProject(): void {
        $user = Auth::user();

        abort_unless(
            $user && (CheckProjectPermissions::isProjectMember($user, $this->authorizedProject()) || $user->can('manage-projects')),
            403
        );
    }

    private function allowIf(bool $allowed): bool {
        if (!$allowed) Toaster::error(__('general.toasts.unauthorized'));

        return $allowed;
    }

    private function isManager(): bool {
        return CheckProjectPermissions::isProjectAdminOrOwner(Auth::user(), $this->authorizedProject());
    }

    /** Project admins and the owner. */
    private function allowManager(): bool {
        return $this->allowIf($this->isManager());
    }

    /** Project admins, the owner and app admins. */
    private function allowManagerOrAppAdmin(): bool {
        return $this->allowIf($this->isManager() || Auth::user()->can('manage-projects'));
    }

    /** The owner and app admins. */
    private function allowOwnerOrAppAdmin(): bool {
        return $this->allowIf($this->authorizedProject()->owner_uuid === Auth::user()->uuid || Auth::user()->can('manage-projects'));
    }

    /** Cards and tasks on the board can only be changed while their sprint is active. */
    private function allowInActiveSprint(Sprint $sprint): bool {
        return $this->allowIf($sprint->status === 'active');
    }

    /** Only people in the project can be assigned. Removing someone who left the project is fine. */
    private function allowAssignee($userUuid, $isChecked): bool {
        $project = $this->authorizedProject();

        return $this->allowIf(!$isChecked
            || $project->owner_uuid === $userUuid
            || $project->members()->where('user_uuid', $userUuid)->exists());
    }

    /** Cards can be moved to other projects, but only to projects that the user manages. */
    private function findMoveTarget(string $type, $uuid): Sprint|Backlog|null {
        $target = $type === 'sprint'
            ? Sprint::where('is_archived', false)->where('uuid', $uuid)->first()
            : Backlog::where('uuid', $uuid)->first();

        $allowed = $target && CheckProjectPermissions::isProjectAdminOrOwner(Auth::user(), $target->project);

        return $this->allowIf($allowed) ? $target : null;
    }
}
