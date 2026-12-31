<?php

declare(strict_types=1);

namespace App\Http\Resources\Mobile;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'username' => $this->username,
            'email' => $this->email,
            'is_active' => (bool) $this->is_active,
            'must_change_password' => (bool) $this->must_change_password,
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'roles' => $this->roles->map(fn ($role) => [
                'key' => $role->name,
                'label' => $role->display_name ?? $role->name,
            ])->values(),
            'permissions' => $this->permissionNames ?? $this->getAllPermissions()->pluck('name')->values(),
            'personnel' => $this->whenLoaded('personnel', fn () => $this->personnel === null ? null : [
                'id' => $this->personnel->id,
                'full_name' => $this->personnel->full_name,
                'position' => $this->personnel->position,
                'nip' => $this->personnel->nip,
                'phone' => $this->personnel->phone,
                'is_active' => (bool) $this->personnel->is_active,
            ]),
            'guardian' => $this->whenLoaded('guardianProfile', fn () => $this->guardianProfile === null ? null : [
                'id' => $this->guardianProfile->id,
                'full_name' => $this->guardianProfile->full_name ?? $this->name,
                'phone' => $this->guardianProfile->phone ?? null,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}