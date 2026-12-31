<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1\Finance;

use App\Http\Requests\Finance\SppRequest;
use App\Services\Finance\SppGenerationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

final class SppController
{
    public function preview(SppRequest $request, SppGenerationService $service): JsonResponse
    {
        $rows = $service->preview($request->validated());
        $toCreate = collect($rows)->where('skip', false)->values();
        $toSkip = collect($rows)->where('skip', true)->values();

        return response()->json([
            'data' => [
                'preview' => $rows,
                'summary' => [
                    'students' => count($rows),
                    'to_create' => $toCreate->count(),
                    'to_skip' => $toSkip->count(),
                    'amount' => (float) $toCreate->sum('amount'),
                ],
            ],
            'message' => 'Pratinjau SPP berhasil dihitung.',
        ]);
    }

    public function generate(SppRequest $request, SppGenerationService $service): JsonResponse
    {
        $key = $request->header('Idempotency-Key');
        $cacheKey = $key === null ? null : 'spp:generate:'.hash('sha256', $key.'|'.json_encode($request->validated()));

        if ($cacheKey !== null && Cache::has($cacheKey)) {
            return response()->json([
                'data' => Cache::get($cacheKey),
                'idempotent' => true,
                'message' => 'Hasil SPP dari permintaan yang sama diambil dari cache.',
            ]);
        }

        $result = $service->generate($request->validated(), $request->user()->id);

        if ($cacheKey !== null) {
            Cache::put($cacheKey, $result, now()->addHour());
        }

        return response()->json([
            'data' => $result,
            'message' => "{$result['created']} tagihan SPP dibuat, {$result['skipped']} dilewati.",
        ]);
    }
}