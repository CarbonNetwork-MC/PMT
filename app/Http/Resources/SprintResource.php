<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SprintResource extends JsonResource
{
    public function toArray(Request $request): array {
        return [
            'uuid' => $this->uuid,
            'name' => $this->name,
            'status' => $this->status,
            // Plain dates, a time in UTC could show the day before
            'start_date' => $this->start_date->format('Y-m-d'),
            'end_date' => $this->end_date->format('Y-m-d'),
            'is_archived' => $this->is_archived,
            'cards_count' => $this->whenCounted('cards'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
