<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Api\Mobile\V1\Concerns\ApiResponse;
use App\Http\Controllers\Api\Mobile\V1\Concerns\Paginates;
use App\Http\Requests\Classrooms\ProcessPromotionRequest;
use App\Http\Requests\Classrooms\PromotionPreviewRequest;
use App\Http\Resources\Mobile\PromotionBatchResource;
use App\Models\ClassroomPromotionBatch;
use App\Services\Classrooms\ClassroomPromotionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ClassroomPromotionController extends Controller
{
    use ApiResponse;
    use Paginates;

    public function preview(PromotionPreviewRequest $request): JsonResponse
    {
        $batch = app(ClassroomPromotionService::class)->preview(
            $request->user(),
            $request->integer('source_academic_year_id'),
            $request->integer('target_academic_year_id'),
            $request->input('plans', []),
        );
        $batch->load(['rows.student', 'rows.sourceClassroom.gradeLevel', 'rows.targetClassroom', 'sourceAcademicYear', 'targetAcademicYear']);

        return response()->json($this->ok(new PromotionBatchResource($batch), 'Pratinjau kenaikan kelas berhasil dibuat.'), 201);
    }

    public function index(Request $request): JsonResponse
    {
        $query = ClassroomPromotionBatch::query()
            ->with(['sourceAcademicYear', 'targetAcademicYear'])
            ->latest('id');

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('source_academic_year_id')) {
            $query->where('source_academic_year_id', (int) $request->query('source_academic_year_id'));
        }
        if ($request->filled('target_academic_year_id')) {
            $query->where('target_academic_year_id', (int) $request->query('target_academic_year_id'));
        }

        $result = $this->paginated($query, $request, PromotionBatchResource::class, 20);

        return response()->json($this->ok($result['data'], 'Daftar riwayat kenaikan kelas berhasil diambil.', $result['meta']), 200);
    }

    public function show(string $batch): JsonResponse
    {
        $model = ClassroomPromotionBatch::query()
            ->with(['rows.student', 'rows.sourceClassroom.gradeLevel', 'rows.targetClassroom', 'sourceAcademicYear', 'targetAcademicYear'])
            ->findOrFail($batch);

        return response()->json($this->ok(new PromotionBatchResource($model), 'Detail proses kenaikan kelas berhasil diambil.'), 200);
    }

    public function process(ProcessPromotionRequest $request, string $batch): JsonResponse
    {
        $model = ClassroomPromotionBatch::findOrFail($batch);

        return DB::transaction(function () use ($request, $model): JsonResponse {
            $locked = ClassroomPromotionBatch::whereKey($model->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'completed') {
                $locked->load(['rows.student', 'rows.sourceClassroom.gradeLevel', 'rows.targetClassroom', 'sourceAcademicYear', 'targetAcademicYear']);

                return response()->json($this->ok([
                    'batch' => new PromotionBatchResource($locked),
                    'replayed' => true,
                ], 'Proses kenaikan kelas sudah selesai; hasil sebelumnya dikembalikan.'), 200);
            }

            if ($locked->status === 'processing') {
                return response()->json($this->error('Batch sedang diproses. Coba lagi setelah proses selesai.', 409, [], 'BATCH_PROCESSING'), 409);
            }

            if ($locked->status !== 'previewed') {
                return response()->json($this->error('Batch pratinjau tidak siap diproses atau sudah diproses.', 422, [], 'BATCH_NOT_READY'), 422);
            }

            app(ClassroomPromotionService::class)->process($request->user(), $locked);
            $locked->load(['rows.student', 'rows.sourceClassroom.gradeLevel', 'rows.targetClassroom', 'sourceAcademicYear', 'targetAcademicYear']);

            return response()->json($this->ok([
                'batch' => new PromotionBatchResource($locked),
                'replayed' => false,
            ], 'Kenaikan kelas berhasil diproses.'), 200);
        });
    }
}