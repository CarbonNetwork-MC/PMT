<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectMember extends Model
{
    protected $primaryKey = 'user_uuid';
    protected $keyType = 'string';
    public $incrementing = false;
    protected $fillable = [
        'project_uuid',
        'user_uuid',
        'project_role_id',
    ];

    // The key is project + user. Without the project, saving or deleting one membership changes all memberships of the user.
    protected function setKeysForSaveQuery($query) {
        return parent::setKeysForSaveQuery($query)->where('project_uuid', $this->getOriginal('project_uuid', $this->project_uuid));
    }

    public function project(): BelongsTo {
        return $this->belongsTo(Project::class, 'project_id', 'uuid');
    }

    public function user(): BelongsTo {
        return $this->belongsTo(User::class, 'user_uuid', 'uuid');
    }

    public function role(): BelongsTo {
        return $this->belongsTo(ProjectRole::class, 'project_role_id', 'id');
    }
}
