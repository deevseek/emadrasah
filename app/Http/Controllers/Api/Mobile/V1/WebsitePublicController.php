<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Api\Mobile\V1\Concerns\ApiResponse;
use App\Http\Controllers\Api\Mobile\V1\Concerns\Paginates;
use App\Http\Resources\Mobile\LandingNewsResource;
use App\Http\Resources\Mobile\LandingNewsSummaryResource;
use App\Http\Resources\Mobile\WebsiteHomeResource;
use App\Models\LandingNews;
use App\Services\Website\LandingPageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WebsitePublicController extends Controller
{
    use ApiResponse;
    use Paginates;

    public function home(LandingPageService $service): JsonResponse
    {
        return response()->json($this->ok(new WebsiteHomeResource($service->data(false)), 'Konten website berhasil diambil.'), 200);
    }

    public function news(Request $request): JsonResponse
    {
        $query = LandingNews::published();

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(fn ($inner) => $inner
                ->where('title', 'like', '%'.$search.'%')
                ->orWhere('category', 'like', '%'.$search.'%')
                ->orWhere('excerpt', 'like', '%'.$search.'%'));
        }
        if ($request->filled('category')) {
            $query->where('category', $request->input('category'));
        }

        $sort = (string) $request->query('sort', 'latest');
        $query->when($sort === 'oldest', fn ($q) => $q->orderBy('published_at')->orderBy('id'), fn ($q) => $q->orderByDesc('published_at')->orderByDesc('id'));

        $result = $this->paginated($query, $request, LandingNewsSummaryResource::class, 50);

        return response()->json($this->ok($result['data'], 'Daftar berita berhasil diambil.', $result['meta']), 200);
    }

    public function show(string $slug): JsonResponse
    {
        $news = LandingNews::published()->with('author')->where('slug', $slug)->firstOrFail();
        $news->increment('views');

        return response()->json($this->ok(new LandingNewsResource($news->fresh()), 'Berita berhasil diambil.'), 200);
    }
}