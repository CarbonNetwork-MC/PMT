<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array {
        return [
            // Email is left out on purpose, project tokens are shared with external tools.
            'uuid' => $this->uuid,
            'name' => $this->name,
        ];
    }
}
