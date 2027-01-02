<?php

namespace App\Http\Resources\Mobile;

use Illuminate\Http\Resources\Json\JsonResource;

class LandingNewsSummaryResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'category' => $this->category,
            'excerpt' => $this->excerpt,
            'image_url' => $this->featured_image ? asset('storage/'.$this->featured_image) : null,
            'published_at' => $this->published_at?->toIso8601String(),
            'featured' => (bool) $this->featured,
        ];
    }
}