<?php

namespace App\Http\Resources\Mobile;

use Illuminate\Http\Resources\Json\JsonResource;

class LandingContentSummaryResource extends JsonResource
{
    public function toArray($request): array
    {
        $image = $this->image ?? $this->photo ?? $this->featured_image ?? null;
        $news = $this->type === 'news';

        return [
            'id' => $this->id,
            'type' => $this->type,
            'title' => $this->title ?? $this->name,
            'name' => $this->name ?? null,
            'slug' => $this->slug,
            'category' => $this->category ?? null,
            'status' => $news ? ($this->status ?? 'draft') : null,
            'is_active' => $news ? null : (bool) ($this->is_active ?? true),
            'excerpt' => $this->excerpt ?? $this->summary ?? null,
            'description' => $this->description ?? null,
            'image_url' => $image ? asset('storage/'.$image) : null,
            'featured' => (bool) ($this->featured ?? false),
            'sort_order' => (int) $this->sort_order,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

class LandingContentResource extends JsonResource
{
    public function toArray($request): array
    {
        $image = $this->image ?? $this->photo ?? $this->featured_image ?? null;
        $news = $this->type === 'news';

        return [
            'id' => $this->id,
            'type' => $this->type,
            'title' => $this->title ?? $this->name,
            'name' => $this->name ?? null,
            'slug' => $this->slug,
            'category' => $this->category ?? null,
            'excerpt' => $this->excerpt ?? $this->summary ?? null,
            'summary' => $this->summary ?? null,
            'description' => $this->description ?? null,
            'content' => $this->content ?? null,
            'relation' => $this->relation ?? null,
            'rating' => $this->rating ?? null,
            'year' => $this->year ?? null,
            'date' => $this->date?->toDateString() ?? $this->date,
            'status' => $news ? ($this->status ?? 'draft') : null,
            'is_active' => $news ? null : (bool) ($this->is_active ?? true),
            'published_at' => $this->published_at?->toIso8601String(),
            'featured' => (bool) ($this->featured ?? false),
            'image_url' => $image ? asset('storage/'.$image) : null,
            'sort_order' => (int) $this->sort_order,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}