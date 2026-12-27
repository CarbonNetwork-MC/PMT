<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BacklogCardResource extends JsonResource
{
    public function toArray(Request $request): array {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'backlog_uuid' => $this->backlog_uuid,
            'approval_status' => $this->approval_status,
            'card_index' => $this->card_index,
            'assignees' => AssigneeResource::collection($this->whenLoaded('assignees')),
            'tasks_count' => $this->whenHas('tasks_count'),
            'tasks_done_count' => $this->whenHas('tasks_done_count'),
            'tasks' => TaskResource::collection($this->whenLoaded('tasks')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
