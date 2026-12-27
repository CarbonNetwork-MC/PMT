<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LogResource extends JsonResource
{
    public function toArray(Request $request): array {
        return [
            'id' => $this->id,
            'action' => $this->action,
            'table' => $this->table,
            // Descriptions are stored as HTML for the dashboard
            'description' => html_entity_decode(strip_tags($this->description ?? ''), ENT_QUOTES),
            'data' => json_decode($this->data, true),
            'user' => [
                'uuid' => $this->user_uuid,
                'name' => $this->user?->name,
            ],
            'token_id' => $this->token_id,
            'sprint_uuid' => $this->sprint_uuid,
            'backlog_uuid' => $this->backlog_uuid,
            'card_id' => $this->card_id,
            'task_id' => $this->task_id,
            'backlog_card_id' => $this->backlog_card_id,
            'backlog_task_id' => $this->backlog_task_id,
            'created_at' => $this->created_at,
        ];
    }
}
