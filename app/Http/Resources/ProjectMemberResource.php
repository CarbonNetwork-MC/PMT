<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProjectMemberResource extends JsonResource
{
    public function toArray(Request $request): array {
        return [
            'uuid' => $this->user_uuid,
            'name' => $this->user?->name,
            'role' => $this->role?->slug,
        ];
    }
}
