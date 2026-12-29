<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

class TaskResource extends JsonResource
{
    public function toArray(Request $request): array {
        return [
            'id' => $this->id,
            'description' => $this->description,
            'status' => $this->status,
            'task_index' => $this->task_index,
            // Backlog tasks do not have these columns
            'deadline' => $this->whenHas('deadline', fn ($deadline) => $deadline ? Carbon::parse($deadline) : null),
            'estimated_time' => $this->whenHas('estimated_time'),
            'actual_time' => $this->whenHas('actual_time'),
            'assignees' => AssigneeResource::collection($this->whenLoaded('assignees')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
