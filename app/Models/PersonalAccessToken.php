<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laravel\Sanctum\PersonalAccessToken as SanctumPersonalAccessToken;

class PersonalAccessToken extends SanctumPersonalAccessToken
{
    // Every token can read, these can be added
    public const WRITE_ABILITIES = ['cards:write', 'backlog:write', 'sprints:manage', 'cards:approve', 'cards:delete'];

    public function creator(): BelongsTo {
        return $this->belongsTo(User::class, 'created_by', 'uuid');
    }
}
