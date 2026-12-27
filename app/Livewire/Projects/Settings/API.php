<?php

namespace App\Livewire\Projects\Settings;

use App\Helpers\CheckIfUserIsAdmin;
use App\Helpers\CheckProjectPermissions;
use App\Models\Log;
use App\Models\PersonalAccessToken;
use App\Models\Project;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Masmerise\Toaster\Toaster;

class API extends Component
{
    public $project;

    public $tokenName = '';
    public $expiresInDays = '90';
    public $writeAbilities = [];
    public $apiToken;

    public $revokeTokenId;
    public $showRevokeTokenModal = false;

    public $isProjectOwner;
    public $isAppAdmin;

    public function mount($uuid) {
        $this->project = Project::where('uuid', $uuid)->firstOrFail();

        $this->isProjectOwner = auth()->user()->uuid === $this->project->owner_uuid;
        $this->isAppAdmin = auth()->user()->can('manage-projects');
    }

    // Checked on every action, because route middleware does not run on Livewire updates
    private function canManageTokens(): bool {
        $user = Auth::user();

        if (CheckProjectPermissions::isProjectAdminOrOwner($user, $this->project) || $user->can('manage-projects')) {
            return true;
        }

        Toaster::error(__('general.toasts.unauthorized'));
        return false;
    }

    public function generateApiToken() {
        if (!$this->canManageTokens()) return;

        $this->validate([
            'tokenName' => 'required|string|max:255',
            'expiresInDays' => 'required|in:30,90,365,never',
            'writeAbilities' => 'array',
            'writeAbilities.*' => ['distinct', Rule::in(PersonalAccessToken::WRITE_ABILITIES)],
        ]);

        $expiresAt = $this->expiresInDays === 'never' ? null : now()->addDays((int) $this->expiresInDays);

        $this->apiToken = DB::transaction(function () use ($expiresAt) {
            $token = $this->project->createToken($this->tokenName, ['project:read', ...$this->writeAbilities], $expiresAt);
            $token->accessToken->forceFill(['created_by' => Auth::user()->uuid])->save();

            $this->logTokenChange('create', $this->tokenName, 'logs.api_tokens.created');

            return $token->plainTextToken;
        });

        $this->reset('tokenName', 'expiresInDays', 'writeAbilities');
    }

    public function revokeToken($tokenId) {
        if (!$this->canManageTokens()) return;

        $this->revokeTokenId = $tokenId;
        $this->showRevokeTokenModal = true;
    }

    public function confirmRevokeToken() {
        if (!$this->canManageTokens()) return;

        $token = $this->project->tokens()->findOrFail($this->revokeTokenId);

        DB::transaction(function () use ($token) {
            $token->delete();

            $this->logTokenChange('delete', $token->name, 'logs.api_tokens.revoked');
        });

        $this->reset('apiToken', 'revokeTokenId', 'showRevokeTokenModal');

        Toaster::success(__('settings.toast.api_token_revoked'));
    }

    private function logTokenChange(string $action, string $name, string $description): void {
        Log::create([
            'user_uuid' => auth()->user()->uuid,
            'project_uuid' => $this->project->uuid,
            'action' => $action,
            'table' => 'personal_access_tokens',
            'data' => json_encode(['name' => $name]),
            // Log descriptions are rendered as HTML
            'description' => __($description, ['token' => e($name)]),
            'environment' => app()->environment(),
            'by_admin' => CheckIfUserIsAdmin::check(Auth::user(), $this->project->uuid)
        ]);
    }

    public function render() {
        return view('livewire.projects.settings.api', [
            'tokens' => $this->project->tokens()->with('creator')->latest('id')->get(),
        ]);
    }
}
