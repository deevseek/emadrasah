<?php

declare(strict_types=1);

namespace App\Services\Website;

use App\Http\Requests\Website\SaveContentRequest;
use App\Models\{LandingAchievement, LandingFacility, LandingNews, LandingProgram, LandingTestimonial};
use App\Services\Website\MediaService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class WebsiteContentService
{
    public function __construct(private MediaService $media)
    {
    }

    public const TYPES = [
        'program' => [
            'model' => LandingProgram::class,
            'label' => 'Program unggulan',
            'singular' => 'program',
            'image' => 'image',
            'content_field' => null,
        ],
        'facility' => [
            'model' => LandingFacility::class,
            'label' => 'Fasilitas',
            'singular' => 'fasilitas',
            'image' => 'image',
            'content_field' => null,
        ],
        'achievement' => [
            'model' => LandingAchievement::class,
            'label' => 'Prestasi',
            'singular' => 'prestasi',
            'image' => 'image',
            'content_field' => null,
        ],
        'news' => [
            'model' => LandingNews::class,
            'label' => 'Berita dan kegiatan',
            'singular' => 'berita',
            'image' => 'featured_image',
            'content_field' => 'content',
            'status' => true,
        ],
        'testimonial' => [
            'model' => LandingTestimonial::class,
            'label' => 'Testimoni',
            'singular' => 'testimoni',
            'image' => 'photo',
            'content_field' => 'content',
        ],
    ];

    public function meta(string $type): array
    {
        return self::TYPES[$type] ?? abort(404);
    }

    public function model(string $type): string
    {
        return $this->meta($type)['model'];
    }

    public function isNews(string $type): bool
    {
        return ($this->meta($type)['status'] ?? false) === true;
    }

    public function payload(SaveContentRequest $request, string $type, ?Model $item = null): array
    {
        $allowed = match ($type) {
            'program' => ['title', 'slug', 'icon', 'summary', 'description', 'sort_order', 'is_active', 'featured'],
            'facility' => ['name', 'slug', 'description', 'icon', 'sort_order', 'is_active'],
            'achievement' => ['title', 'category', 'description', 'year', 'date', 'sort_order', 'is_active', 'featured'],
            'news' => ['title', 'slug', 'category', 'excerpt', 'content', 'published_at', 'status', 'featured'],
            'testimonial' => ['name', 'relation', 'content', 'rating', 'sort_order', 'is_active'],
        };

        $input = $request->validated();
        if ($type === 'testimonial') {
            $input['content'] = $request->input('description');
        }

        $data = collect($input)->only($allowed)->all();
        if ($type !== 'news') {
            $data['is_active'] = $request->boolean('is_active');
        }
        if (in_array($type, ['program', 'achievement', 'news'], true)) {
            $data['featured'] = $request->boolean('featured');
        }
        if (in_array($type, ['program', 'facility', 'news'], true)) {
            $base = $data['title'] ?? $data['name'] ?? '';
            $data['slug'] = ($data['slug'] ?? null) ?: Str::slug($base).'-'.Str::lower(Str::random(5));
        }

        if ($type === 'news') {
            $data['author_id'] = $request->user()->id;
            if (($data['status'] ?? 'draft') === 'published' && empty($data['published_at'])) {
                $data['published_at'] = now();
            }
            $field = 'featured_image';
        } elseif ($type === 'testimonial') {
            $field = 'photo';
        } else {
            $field = 'image';
        }

        $data[$field] = $this->media->replace($request->file('image'), $item?->{$field}, $type);

        return $data;
    }

    public function save(SaveContentRequest $request, string $type, ?Model $item = null): Model
    {
        $model = $item ?? app()->make($this->model($type));
        $model->fill($this->payload($request, $type, $item))->save();

        return $model;
    }

    public function delete(Model $item, string $type): void
    {
        $this->media->delete($item->{$this->meta($type)['image']} ?? null);
        $item->delete();
    }

    public function publish(Model $item, string $type): Model
    {
        if ($this->isNews($type)) {
            $item->status = 'published';
            if (! $item->published_at) {
                $item->published_at = now();
            }
        } else {
            $item->is_active = true;
        }

        $item->save();

        return $item;
    }

    public function archive(Model $item, string $type): Model
    {
        if ($this->isNews($type)) {
            $item->status = 'draft';
        } else {
            $item->is_active = false;
        }

        $item->save();

        return $item;
    }
}