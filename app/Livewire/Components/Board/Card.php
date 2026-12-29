<?php

namespace App\Livewire\Components\Board;

use App\Actions\MoveCard;
use App\Helpers\CheckIfUserIsAdmin;
use App\Helpers\CheckProjectPermissions;
use App\Livewire\Concerns\AuthorizesProject;
use App\Models\Card as CardModel;
use App\Models\CardAssignee;
use App\Models\Log;
use App\Models\Project;
use App\Models\Sprint;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Masmerise\Toaster\Toaster;
use Throwable;

class Card extends Component
{
    use AuthorizesProject;

    #[Locked]
    public $cardId;
    public $card;
    public $users;

    public $search = '';
    public $filteredUsers = [];
    public $deadlineInput;

    public $isProjectAdminOrOwner = false;

    // Card Move Properties
    public $projects;
    public $entities;

    public $selectedProject;
    public $selectedProjectUuid;

    public $selectedEntityUuid;

    public $sprintOrBacklog = 'sprint';
    public $column;
    public $position = 'top';

    protected function authorizedProject(): Project {
        return $this->card->sprint->project;
    }

    public function mount($card, $users) {
        $this->cardId = $card->id;
        $this->users = $users;
        $this->filteredUsers = $users;
        $this->deadlineInput = $card->deadline ? \Carbon\Carbon::parse($card->deadline)->format('Y-m-d\TH:i') : null;

        $this->isProjectAdminOrOwner = CheckProjectPermissions::isProjectAdminOrOwner(Auth::user(), $card->column->project);

        $this->loadCard();

        // Load projects for move options
        $user = Auth::user();
        $ownedProjects = $user->ownedProjects()->get();
        $projectsWhereAdmin = $user->projectsWhereAdmin()->get();

        $this->projects = $ownedProjects->merge($projectsWhereAdmin)->unique('uuid');

        $this->selectedProject = $this->projects->where('uuid', $this->card->sprint->project->uuid)->first();
        $this->selectedProjectUuid = $this->selectedProject ? $this->selectedProject->uuid : null;
        $this->column = $this->selectedProject ? $this->selectedProject->columns()->first()->id : null;

        $this->entities = $this->selectedProject ? $this->selectedProject->sprints->where('is_archived', false) : collect();
        $this->selectedEntityUuid = $this->entities->first() ? $this->entities->first()->uuid : null;
    }

    public function updated($key, $value) {
        if ($key === 'selectedProjectUuid') {
            $this->selectedProject = $this->projects->firstWhere('uuid', $value);

            if ($this->selectedProject) {
                $this->entities = $this->sprintOrBacklog === 'sprint'
                    ? $this->selectedProject->sprints->where('is_archived', false)
                    : $this->selectedProject->backlogs;
                $this->selectedEntityUuid = optional($this->entities->first())->uuid;
                $this->column = optional($this->selectedProject->columns()->first())->id;
            }
        } elseif ($key === 'sprintOrBacklog') {
            if ($this->selectedProject) {
                $this->entities = $value === 'sprint'
                    ? $this->selectedProject->sprints->where('is_archived', false)
                    : $this->selectedProject->backlogs;
                $this->selectedEntityUuid = optional($this->entities->first())->uuid;
            }
        }
    }

    public function updatedSearch() {
        $searchTerm = strtolower($this->search);
        $this->filteredUsers = $this->users->filter(function ($user) use ($searchTerm) {
            return str_contains(strtolower($user->name), $searchTerm) || str_contains(strtolower($user->email), $searchTerm);
        });
    }

    public function loadCard() {
        $this->card = CardModel::with('assignees.user')->find($this->cardId);
        $this->deadlineInput = $this->card->deadline ? \Carbon\Carbon::parse($this->card->deadline)->format('Y-m-d\TH:i') : null;
    }

    public function selectCard() {
        $this->dispatch('cardSelected', ['cardId' => $this->cardId]);
    }

    #[On('cardRefreshed')]
    public function handleCardRefreshed($data) {
        if ($data['cardId'] == $this->cardId) {
            $this->loadCard();
        }
    }

    public function toggleAssignee($userUuid, $isChecked) {
        if (!($this->allowInActiveSprint($this->card->sprint) && $this->allowAssignee($userUuid, $isChecked))) return;

        if ($isChecked) {
            CardAssignee::firstOrCreate([
                'card_id' => $this->cardId,
                'user_uuid' => $userUuid,
            ]);
        } else {
            CardAssignee::where('card_id', $this->cardId)
                ->where('user_uuid', $userUuid)
                ->delete();
        }

        Log::create([
            'user_uuid' => auth()->user()->uuid,
            'project_uuid' => $this->card->sprint->project_uuid,
            'sprint_uuid' => $this->card->sprint_uuid,
            'card_id' => $this->cardId,
            'action' => $isChecked ? 'create' : 'delete',
            'table' => 'card_assignees',
            'data' => json_encode(['user_uuid' => $userUuid]),
            'description' => $isChecked
                ? __('logs.board.card_assignee_added', [
                    'user' => optional($this->users->firstWhere('uuid', $userUuid))->name,
                    'card' => $this->card->id,
                    'sprint' => $this->card->sprint ? $this->card->sprint->name : 'N/A',
                ])
                : __('logs.board.card_assignee_removed', [
                    'user' => optional($this->users->firstWhere('uuid', $userUuid))->name,
                    'card' => $this->card->id,
                    'sprint' => $this->card->sprint ? $this->card->sprint->name : 'N/A',
                ]),
            'environment' => app()->environment(),
            'by_admin' => CheckIfUserIsAdmin::check(Auth::user(), $this->card->sprint->project_uuid)
        ]);

        $this->loadCard();
    }

    public function clearAssignees() {
        if (!$this->allowInActiveSprint($this->card->sprint)) return;

        CardAssignee::where('card_id', $this->cardId)->delete();
        $this->loadCard();

        Log::create([
            'user_uuid' => auth()->user()->uuid,
            'project_uuid' => $this->card->sprint->project_uuid,
            'sprint_uuid' => $this->card->sprint_uuid,
            'card_id' => $this->cardId,
            'action' => 'delete',
            'table' => 'card_assignees',
            'data' => json_encode(['cleared_all_assignees' => true]),
            'description' => __('logs.board.card_assignee_removed_all', [
                'card' => $this->card->title,
                'sprint' => $this->card->sprint ? $this->card->sprint->name : 'N/A',
            ]),
            'environment' => app()->environment(),
            'by_admin' => CheckIfUserIsAdmin::check(Auth::user(), $this->card->sprint->project_uuid)
        ]);
    }

    public function assignToMe() {
        if (!$this->allowInActiveSprint($this->card->sprint)) return;

        CardAssignee::firstOrCreate([
            'card_id' => $this->cardId,
            'user_uuid' => auth()->user()->uuid,
        ]);

        Log::create([
            'user_uuid' => auth()->user()->uuid,
            'project_uuid' => $this->card->sprint->project_uuid,
            'sprint_uuid' => $this->card->sprint_uuid,
            'card_id' => $this->cardId,
            'action' => 'create',
            'table' => 'card_assignees',
            'data' => json_encode(['user_uuid' => auth()->user()->uuid]),
            'description' => __('logs.board.card_assignee_added', [
                'user' => auth()->user()->name,
                'card' => $this->card->id,
                'sprint' => $this->card->sprint ? $this->card->sprint->name : 'N/A',
            ]),
            'environment' => app()->environment(),
            'by_admin' => CheckIfUserIsAdmin::check(Auth::user(), $this->card->sprint->project_uuid)
        ]);

        $this->loadCard();
    }

    public function deleteCard() {
        $this->dispatch('cardDeleteInitiated', ['cardId' => $this->cardId]);
    }
    
    public function moveCard(MoveCard $moveCard) {
        if (!($this->allowManager() && $this->allowInActiveSprint($this->card->sprint))) return;

        $card = CardModel::findOrFail($this->cardId);

        $target = $this->findMoveTarget($this->sprintOrBacklog, $this->selectedEntityUuid);
        if (!$target) return;

        try {
            if ($target instanceof Sprint) {
                $moveCard->cardToSprint($card, $target, $this->column, $this->position);
            } else {
                $moveCard->cardToBacklog($card, $target, $this->position);
            }
        } catch (Throwable $exception) {
            report($exception);

            Toaster::error(__('board.toast.card_move_failed'));
            return;
        }

        $this->dispatch('refreshBoard');
    }

    public function makeACopy() {
        $this->dispatch('cardCopyInitiated', ['cardId' => $this->cardId]);
    }

    public function updateCardDeadline() {
        if (!$this->allowInActiveSprint($this->card->sprint)) return;

        $this->validate([
            'deadlineInput' => ['nullable', 'date'],
        ]);

        $card = CardModel::find($this->cardId);
        $card->update([
            'deadline' => $this->deadlineInput
                ? \Carbon\Carbon::parse($this->deadlineInput)
                : null,
        ]);

        Log::create([
            'user_uuid' => auth()->user()->uuid,
            'project_uuid' => $this->card->sprint->project_uuid,
            'sprint_uuid' => $this->card->sprint_uuid,
            'card_id' => $this->cardId,
            'action' => 'update',
            'table' => 'cards',
            'data' => json_encode(['new_deadline' => $this->deadlineInput]),
            'description' => $this->deadlineInput
                ? __('logs.board.card_deadline_updated', [
                    'card' => $card->title, 
                    'deadline' => $this->deadlineInput,
                    'sprint' => $this->card->sprint ? $this->card->sprint->name : 'N/A',
                ])
                : __('logs.board.card_deadline_cleared', [
                    'card' => $card->title,
                    'sprint' => $this->card->sprint ? $this->card->sprint->name : 'N/A',
                ]),
            'environment' => app()->environment(),
            'by_admin' => CheckIfUserIsAdmin::check(Auth::user(), $this->card->sprint->project_uuid)
        ]);

        $this->loadCard();
        $this->dispatch('refreshBoard');
    }

    public function render()
    {
        return view('livewire.components.board.card');
    }
}