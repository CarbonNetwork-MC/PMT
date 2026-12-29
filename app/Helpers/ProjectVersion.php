<?php

namespace App\Helpers;

use App\Models\Project;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A code that changes with every change in a project. Open pages compare it to know when to refresh.
 * It is renewed by every project log, so a change that is not logged has to call renew() itself.
 */
class ProjectVersion
{
    public static function current(Project|string $project): string {
        return Cache::get(self::key($project), '');
    }

    public static function renew(Project|string $project): void {
        $key = self::key($project);

        // Not before the change is saved, otherwise pages refresh too early and miss it
        DB::afterCommit(fn () => Cache::forever($key, Str::random(12)));
    }

    private static function key(Project|string $project): string {
        return 'project-version:' . ($project instanceof Project ? $project->uuid : $project);
    }
}
