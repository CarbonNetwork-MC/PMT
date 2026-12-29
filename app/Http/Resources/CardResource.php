<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

class CardResource extends JsonResource
{
    public function toArray(Request $request): array {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'sprint_uuid' => $this->sprint_uuid,
            'column_id' => $this->column_id,
            'column' => new ColumnResource($this->whenLoaded('column')),
            'approval_status' => $this->approval_status,
            'card_index' => $this->card_index,
            'deadline' => $this->deadline ? Carbon::parse($this->deadline) : null,
            'assignees' => AssigneeResource::collection($this->whenLoaded('assignees')),
            'tasks_count' => $this->whenHas('tasks_count'),
            'tasks_done_count' => $this->whenHas('tasks_done_count'),
            'tasks' => TaskResource::collection($this->whenLoaded('tasks')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
