<?php

namespace App\Http\Resources\Mobile;

use Illuminate\Http\Resources\Json\JsonResource;

class LandingCardResource extends JsonResource
{
    public function toArray($request): array
    {
        $image = $this->image ?? $this->photo ?? null;

        return [
            'id' => $this->id,
            'title' => $this->title ?? $this->name,
            'name' => $this->name ?? null,
            'slug' => $this->slug,
            'excerpt' => $this->summary ?? $this->excerpt ?? null,
            'description' => $this->description ?? null,
            'category' => $this->category ?? null,
            'year' => $this->year ?? null,
            'date' => $this->date?->toDateString() ?? $this->date,
            'rating' => $this->rating ?? null,
            'relation' => $this->relation ?? null,
            'image_url' => $image ? asset('storage/'.$image) : null,
            'is_active' => (bool) $this->is_active,
            'featured' => (bool) ($this->featured ?? false),
            'sort_order' => (int) $this->sort_order,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}