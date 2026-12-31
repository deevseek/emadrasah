<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1\Finance;

use App\Http\Controllers\Api\Mobile\V1\Concerns\Paginates;
use App\Http\Requests\Finance\FeeTypeRequest;
use App\Http\Resources\Mobile\FeeTypeResource;
use App\Models\Finance\FeeType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class FeeTypeController
{
    use Paginates;

    public function index(Request $request): JsonResponse
    {
        $query = FeeType::query();

        if ($request->filled('search')) {
            $search = (string) $request->query('search');
            $query->where(fn ($q) => $q->where('code', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"));
        }
        if ($request->filled('active')) {
            $query->where('active', $request->boolean('active'));
        }

        $sort = in_array($request->query('sort'), ['code', 'name', 'created_at'], true) ? (string) $request->query('sort') : 'code';
        $direction = $request->query('direction') === 'desc' ? 'desc' : 'asc';

        return response()->json($this->paginated($query->orderBy($sort, $direction), $request, FeeTypeResource::class));
    }

    public function show(FeeType $feeType): JsonResponse
    {
        return response()->json(['data' => new FeeTypeResource($feeType), 'message' => 'Jenis tagihan dimuat.']);
    }

    public function store(FeeTypeRequest $request): JsonResponse
    {
        $feeType = FeeType::create($request->validated() + ['active' => $request->boolean('active')]);
        activity('finance-fee-type')->performedOn($feeType)->log('Jenis tagihan dibuat.');

        return response()->json(['data' => new FeeTypeResource($feeType), 'message' => 'Jenis tagihan berhasil dibuat.']);
    }

    public function update(FeeTypeRequest $request, FeeType $feeType): JsonResponse
    {
        $feeType->update($request->validated() + [
            'active' => $request->has('active') ? $request->boolean('active') : $feeType->active,
        ]);
        activity('finance-fee-type')->performedOn($feeType)->log('Jenis tagihan diperbarui.');

        return response()->json(['data' => new FeeTypeResource($feeType), 'message' => 'Jenis tagihan diperbarui.']);
    }

    public function toggle(FeeType $feeType): JsonResponse
    {
        $feeType->update(['active' => ! $feeType->active]);
        activity('finance-fee-type')->performedOn($feeType)->log('Status jenis tagihan diubah.');

        return response()->json(['data' => new FeeTypeResource($feeType), 'message' => 'Status jenis tagihan diperbarui.']);
    }
}