<?php

namespace App\Models;

use App\Helpers\ProjectVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectColumn extends Model
{
    // Changes to columns are not logged
    protected static function booted(): void {
        static::saved(fn (ProjectColumn $column) => ProjectVersion::renew($column->project_uuid));
        static::deleted(fn (ProjectColumn $column) => ProjectVersion::renew($column->project_uuid));
    }

    protected $fillable = [
        'project_uuid',
        'name',
        'type',
        'position',
        'column_type',
        'color_id',
    ];

    public function project(): BelongsTo {
        return $this->belongsTo(Project::class, 'project_uuid', 'uuid');
    }

    public function color(): BelongsTo {
        return $this->belongsTo(ColumnColor::class, 'color_id');
    }

    public function cards(): HasMany {
        return $this->hasMany(Card::class, 'column_id');
    }
}
