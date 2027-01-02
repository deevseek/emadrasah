<?php

namespace App\Http\Resources\Mobile;

use Illuminate\Http\Resources\Json\JsonResource;

class LandingStatisticResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'label' => $this->label,
            'icon' => $this->icon,
            'value' => $this->resolved_value ?? $this->manual_value,
            'suffix' => $this->suffix,
            'sort_order' => (int) $this->sort_order,
        ];
    }
}

class LandingHighlightResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'icon' => $this->icon,
            'title' => $this->title,
            'description' => $this->description,
            'sort_order' => (int) $this->sort_order,
        ];
    }
}