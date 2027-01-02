<?php

namespace App\Http\Resources\Mobile;

use Illuminate\Http\Resources\Json\JsonResource;

class NotificationResource extends JsonResource
{
    public function toArray($request): array
    {
        $data = $this->data ?? [];

        return [
            'id' => $this->id,
            'module' => $data['module_label'] ?? 'Sistem',
            'message' => $data['message'] ?? 'Terdapat pembaruan.',
            'actor' => $data['actor'] ?? null,
            'url' => $data['url'] ?? url('/notifications'),
            'created_at' => $this->created_at?->toIso8601String(),
            'read' => $this->read_at !== null,
        ];
    }
}