<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Api\Mobile\V1\Concerns\ApiResponse;
use App\Http\Controllers\Api\Mobile\V1\Concerns\Paginates;
use App\Http\Requests\Academic\AcademicSubjectRequest;
use App\Http\Resources\Mobile\AcademicSubjectResource;
use App\Models\AcademicSubject;
use App\Services\Academic\AcademicSubjectService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AcademicSubjectController extends Controller
{
    use ApiResponse;
    use Paginates;

    public function index(Request $request): JsonResponse
    {
        $query = AcademicSubject::query();

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(fn ($inner) => $inner
                ->where('name', 'like', '%'.$search.'%')
                ->orWhere('code', 'like', '%'.$search.'%'));
        }
        if ($request->filled('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        $query->orderBy('sort_order')->orderBy('name');

        $result = $this->paginated($query, $request, AcademicSubjectResource::class, 50);

        return response()->json($this->ok($result['data'], 'Daftar mata pelajaran berhasil diambil.', $result['meta']), 200);
    }

    public function show(string $subject): JsonResponse
    {
        $item = AcademicSubject::withCount('teachingJournals')->findOrFail($subject);

        return response()->json($this->ok([
            'subject' => new AcademicSubjectResource($item),
            'journals_count' => (int) $item->teaching_journals_count,
        ], 'Data mata pelajaran berhasil diambil.'), 200);
    }

    public function store(AcademicSubjectRequest $request): JsonResponse
    {
        $subject = app(AcademicSubjectService::class)->create($request->validated(), $request->user());

        return response()->json($this->ok(['subject' => new AcademicSubjectResource($subject->fresh())], 'Mata pelajaran berhasil ditambahkan.'), 201);
    }

    public function update(AcademicSubjectRequest $request, string $subject): JsonResponse
    {
        $item = AcademicSubject::findOrFail($subject);
        $updated = app(AcademicSubjectService::class)->update($item, $request->validated(), $request->user());

        return response()->json($this->ok(['subject' => new AcademicSubjectResource($updated->fresh())], 'Data mata pelajaran berhasil diperbarui.'), 200);
    }

    public function deactivate(Request $request, string $subject): JsonResponse
    {
        $item = AcademicSubject::findOrFail($subject);
        $updated = app(AcademicSubjectService::class)->update($item, ['is_active' => false], $request->user());

        return response()->json($this->ok(['subject' => new AcademicSubjectResource($updated->fresh())], 'Mata pelajaran berhasil nonaktifkan.'), 200);
    }
}