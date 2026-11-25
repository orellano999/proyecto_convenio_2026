<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role->value,
            'active' => $this->active,
            'has_global_scope' => $this->hasGlobalAccess(),
            'unit' => $this->unit === null ? null : [
                'id' => $this->unit->id,
                'name' => $this->unit->name,
                'code' => $this->unit->code,
            ],
        ];
    }
}
