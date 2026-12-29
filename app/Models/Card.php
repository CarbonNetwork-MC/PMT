<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Card extends Model
{
    public const APPROVAL_STATUSES = ['None', 'Approved', 'Needs Work', 'Rejected'];

    protected $fillable = [
        'sprint_uuid',
        'title',
        'description',
        'column_id',
        'approval_status',
        'card_index',
        'deadline',
    ];

    public function scopeWithTaskCounts(Builder $query): void {
        $query->withCount([
            'tasks',
            'tasks as tasks_done_count' => fn ($query) => $query->where('status', 'done'),
        ]);
    }

    public function sprint(): BelongsTo {
        return $this->belongsTo(Sprint::class, 'sprint_uuid', 'uuid');
    }

    public function column(): BelongsTo {
        return $this->belongsTo(ProjectColumn::class, 'column_id');
    }

    public function tasks(): HasMany {
        return $this->hasMany(Task::class, 'card_id');
    }

    public function assignees(): HasMany {
        return $this->hasMany(CardAssignee::class, 'card_id');
    }
}
