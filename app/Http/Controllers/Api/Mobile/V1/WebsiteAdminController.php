<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Api\Mobile\V1\Concerns\ApiResponse;
use App\Http\Requests\Website\SaveContentRequest;
use App\Http\Requests\Website\UpdateSettingsRequest;
use App\Http\Resources\Mobile\LandingContentResource;
use App\Http\Resources\Mobile\LandingContentSummaryResource;
use App\Services\Website\WebsiteContentService;
use App\Services\Website\WebsiteSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WebsiteAdminController extends Controller
{
    use ApiResponse;

    public function index(string $type, Request $request): JsonResponse
    {
        $service = app(WebsiteContentService::class);
        $query = $service->model($type)::query();

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(fn ($inner) => $inner
                ->where('title', 'like', '%'.$search.'%')
                ->orWhere('name', 'like', '%'.$search.'%')
                ->orWhere('category', 'like', '%'.$search.'%')
                ->orWhere('description', 'like', '%'.$search.'%')
                ->orWhere('excerpt', 'like', '%'.$search.'%'));
        }

        if ($service->isNews($type)) {
            if ($request->filled('status')) {
                $query->where('status', $request->input('status'));
            }
        } elseif ($request->filled('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        $sort = (string) $request->query('sort', 'sort_order');
        $query->when($sort === 'latest', fn ($q) => $q->orderByDesc('created_at'), fn ($q) => $q->when($sort === 'oldest', fn ($q2) => $q2->orderBy('created_at'), fn ($q2) => $q2->orderBy('sort_order')->orderBy('id')));

        $result = $this->paginateContent($query, $request, $type, LandingContentSummaryResource::class);

        return response()->json($this->ok($result['data'], 'Daftar konten berhasil diambil.', $result['meta']), 200);
    }

    public function show(string $type, int $id): JsonResponse
    {
        $service = app(WebsiteContentService::class);
        $model = $service->model($type)::findOrFail($id);
        $model->setAttribute('type', $type);

        return response()->json($this->ok(['item' => new LandingContentResource($model)], 'Konten berhasil diambil.'), 200);
    }

    public function store(SaveContentRequest $request, string $type): JsonResponse
    {
        $item = app(WebsiteContentService::class)->save($request, $type);
        $item->setAttribute('type', $type);

        return response()->json($this->ok(['item' => new LandingContentResource($item)], 'Konten berhasil ditambahkan.'), 201);
    }

    public function update(SaveContentRequest $request, string $type, int $id): JsonResponse
    {
        $service = app(WebsiteContentService::class);
        $item = $service->model($type)::findOrFail($id);
        $updated = $service->save($request, $type, $item);
        $updated->setAttribute('type', $type);

        return response()->json($this->ok(['item' => new LandingContentResource($updated)], 'Konten berhasil diperbarui.'), 200);
    }

    public function publish(string $type, int $id): JsonResponse
    {
        $service = app(WebsiteContentService::class);
        $item = $service->model($type)::findOrFail($id);
        $updated = $service->publish($item, $type);
        $updated->setAttribute('type', $type);

        return response()->json($this->ok(['item' => new LandingContentResource($updated)], 'Konten berhasil diterbitkan.'), 200);
    }

    public function archive(string $type, int $id): JsonResponse
    {
        $service = app(WebsiteContentService::class);
        $item = $service->model($type)::findOrFail($id);
        $updated = $service->archive($item, $type);
        $updated->setAttribute('type', $type);

        return response()->json($this->ok(['item' => new LandingContentResource($updated)], 'Konten berhasil diarsipkan.'), 200);
    }

    public function destroy(string $type, int $id): JsonResponse
    {
        $service = app(WebsiteContentService::class);
        $item = $service->model($type)::findOrFail($id);
        $service->delete($item, $type);

        return response()->json($this->ok(['deleted' => true], 'Konten berhasil dihapus.'), 200);
    }

    public function settings(Request $request): JsonResponse
    {
        $service = app(WebsiteSettingsService::class);

        return response()->json($this->ok([
            'groups' => $service->groups(),
            'values' => $service->values(),
        ], 'Pengaturan website berhasil diambil.'), 200);
    }

    public function updateSettings(UpdateSettingsRequest $request): JsonResponse
    {
        $values = app(WebsiteSettingsService::class)->update($request);

        return response()->json($this->ok(['values' => $values], 'Pengaturan website berhasil diperbarui.'), 200);
    }

    /**
     * @return array{data: \Illuminate\Support\Collection, meta: array<string, mixed>}
     */
    private function paginateContent($query, Request $request, string $type, string $resourceClass): array
    {
        $perPage = max(1, min((int) $request->integer('per_page', 50), 100));
        $page = max(1, (int) $request->integer('page', 1));
        $result = $query->paginate($perPage, ['*'], 'page', $page);
        $items = $result->getCollection()->map(fn ($model) => new $resourceClass(tap($model, fn ($m) => $m->setAttribute('type', $type)))->resolve($request))->values();

        return [
            'data' => $items,
            'meta' => ['pagination' => $this->paginationMeta($result)],
        ];
    }

    protected function paginationMeta($result): array
    {
        $to = $result->currentPage() * $result->perPage();

        return [
            'current_page' => $result->currentPage(),
            'per_page' => $result->perPage(),
            'total' => $result->total(),
            'last_page' => $result->lastPage(),
            'from' => max(0, $to - $result->perPage() + 1),
            'to' => min($to, $result->total()),
        ];
    }
}