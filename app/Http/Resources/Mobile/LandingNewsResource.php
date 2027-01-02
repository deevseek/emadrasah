<?php

namespace App\Http\Resources\Mobile;

use Illuminate\Http\Resources\Json\JsonResource;

class LandingNewsResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'category' => $this->category,
            'excerpt' => $this->excerpt,
            'content' => $this->content,
            'image_url' => $this->featured_image ? asset('storage/'.$this->featured_image) : null,
            'published_at' => $this->published_at?->toIso8601String(),
            'featured' => (bool) $this->featured,
            'views' => (int) $this->views,
            'author_name' => $this->author?->name,
            'public_url' => url('/berita/'.$this->slug),
        ];
    }
}