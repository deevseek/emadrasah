<?php

declare(strict_types=1);

namespace App\Http\Resources\Mobile;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class AttendanceDeviceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'personnel' => [
                'id' => $this->personnel_id,
                'full_name' => $this->whenLoaded('personnel', fn () => $this->personnel?->full_name),
            ],
            'device_name' => $this->device_name,
            'browser' => $this->browser,
            'platform' => $this->platform,
            'is_trusted' => (bool) $this->is_trusted,
            'status' => $this->revoked_at !== null ? 'revoked' : ($this->is_trusted ? 'trusted' : 'pending'),
            'status_label' => $this->revoked_at !== null ? 'Dicabut' : ($this->is_trusted ? 'Terverifikasi' : 'Menunggu validasi'),
            'trusted_at' => $this->trusted_at?->toIso8601String(),
            'trusted_by' => $this->whenLoaded('trustedBy', fn () => $this->trustedBy?->only(['id', 'name'])),
            'revoked_at' => $this->revoked_at?->toIso8601String(),
            'first_seen_at' => $this->first_seen_at?->toIso8601String(),
            'last_seen_at' => $this->last_seen_at?->toIso8601String(),
        ];
    }
}
