<?php

namespace App\Helpers;

use App\Models\Log;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

class ActivityLog
{
    /**
     * Write a project log for the current user, or for the creator of the token on API requests.
     *
     * @param array $params Values for the translation, these are escaped because logs are rendered as HTML.
     * @param array $references The ids of the changed records, such as card_id or sprint_uuid.
     */
    public static function write(Project $project, string $action, string $table, array $data, string $description, array $params, array $references = []): void {
        $actor = Auth::user();
        $token = $actor instanceof Project ? $actor->currentAccessToken() : null;
        $user = $token ? User::findOrFail($token->created_by) : $actor;

        Log::create([
            ...$references,
            'user_uuid' => $user->uuid,
            'token_id' => $token?->id,
            'project_uuid' => $project->uuid,
            'action' => $action,
            'table' => $table,
            'data' => json_encode($data),
            'description' => __($description, array_map(fn ($value) => e($value), $params)),
            'environment' => app()->environment(),
            'by_admin' => CheckIfUserIsAdmin::check($user, $project->uuid),
        ]);
    }
}
