<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1\Hrd;

use App\Actions\Hrd\ProcessAttendancePayroll;
use App\Http\Controllers\Api\Mobile\V1\Concerns\Paginates;
use App\Http\Requests\Hrd\StorePayrollBatchRequest;
use App\Http\Requests\Hrd\StorePayrollRequest;
use App\Http\Resources\Mobile\PayrollBatchResource;
use App\Http\Resources\Mobile\PersonnelPayrollResource;
use App\Models\PayrollPaymentBatch;
use App\Models\PersonnelPayroll;
use App\Services\Hrd\PayrollPaymentBatchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PayrollController
{
    use Paginates;

    public function index(Request $request): JsonResponse
    {
        abort_unless(
            $request->user()?->can('personnel-payroll.view') === true || $request->user()?->can('personnel-payroll.view-own') === true,
            403,
            'Anda tidak memiliki izin melihat payroll.'
        );

        $query = PersonnelPayroll::query()->with(['personnel:id,full_name', 'createdBy:id,name']);
        if ($request->user()?->can('personnel-payroll.view') !== true) {
            $query->where('personnel_id', $request->user()->personnel?->id ?? 0);
        }
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('period_from')) {
            $query->whereDate('period_start', '>=', $request->query('period_from'));
        }
        if ($request->filled('period_to')) {
            $query->whereDate('period_end', '<=', $request->query('period_to'));
        }

        return response()->json($this->paginated($query->latest('period_start'), $request, PersonnelPayrollResource::class));
    }

    public function show(Request $request, PersonnelPayroll $payroll): JsonResponse
    {
        abort_unless(
            $request->user()?->can('personnel-payroll.view') === true || $request->user()?->can('personnel-payroll.view-own') === true,
            403,
            'Anda tidak memiliki izin melihat payroll.'
        );
        if ($request->user()?->can('personnel-payroll.view') !== true && $payroll->personnel_id !== $request->user()->personnel?->id) {
            abort(404);
        }

        return response()->json([
            'data' => new PersonnelPayrollResource($payroll->load(['personnel:id,full_name', 'createdBy:id,name'])),
            'message' => 'Detail payroll dimuat.',
        ]);
    }

    public function store(StorePayrollRequest $request, ProcessAttendancePayroll $action): JsonResponse
    {
        $personnel = ($request->user()?->can('personnel-payroll.create') === true && $request->filled('personnel_id'))
            ? \App\Models\Personnel::findOrFail((int) $request->validated('personnel_id'))
            : $request->user()->personnel;
        abort_if($personnel === null, 403, 'Akun belum terhubung dengan data personalia aktif.');

        $payroll = $action->handle($personnel, $request->validated(), $request->user());

        return response()->json([
            'data' => new PersonnelPayrollResource($payroll->load(['personnel:id,full_name', 'createdBy:id,name'])),
            'message' => 'Payroll berhasil diproses.',
        ], 201);
    }

    public function batches(Request $request): JsonResponse
    {
        abort_unless($request->user()?->can('personnel-payroll.view') === true, 403, 'Anda tidak memiliki izin melihat batch payroll.');

        $query = PayrollPaymentBatch::query()
            ->with(['disbursements.personnel:id,full_name', 'createdBy:id,name', 'approvedBy:id,name', 'executedBy:id,name'])
            ->latest('id');

        return response()->json($this->paginated($query, $request, PayrollBatchResource::class));
    }

    public function batchShow(Request $request, PayrollPaymentBatch $batch): JsonResponse
    {
        abort_unless($request->user()?->can('personnel-payroll.view') === true, 403, 'Anda tidak memiliki izin melihat batch payroll.');

        return response()->json([
            'data' => new PayrollBatchResource($batch->load(['disbursements.personnel:id,full_name', 'createdBy:id,name', 'approvedBy:id,name', 'executedBy:id,name'])),
            'message' => 'Detail batch payroll dimuat.',
        ]);
    }

    public function batchStore(StorePayrollBatchRequest $request, PayrollPaymentBatchService $service): JsonResponse
    {
        $batch = $service->create($request->validated('payroll_ids'), $request->user());

        return response()->json([
            'data' => new PayrollBatchResource($batch->load(['disbursements.personnel:id,full_name', 'createdBy:id,name', 'approvedBy:id,name', 'executedBy:id,name'])),
            'message' => 'Batch pembayaran payroll dibuat.',
        ], 201);
    }

    public function batchApprove(PayrollPaymentBatch $batch, Request $request, PayrollPaymentBatchService $service): JsonResponse
    {
        abort_unless($request->user()?->can('personnel-payroll.approve') === true, 403, 'Anda tidak memiliki izin menyetujui batch payroll.');
        $service->approve($batch, $request->user());
        $batch->refresh();

        return response()->json([
            'data' => new PayrollBatchResource($batch->load(['disbursements.personnel:id,full_name', 'createdBy:id,name', 'approvedBy:id,name', 'executedBy:id,name'])),
            'message' => 'Batch payroll disetujui.',
        ]);
    }

    public function batchExecute(PayrollPaymentBatch $batch, Request $request, PayrollPaymentBatchService $service): JsonResponse
    {
        abort_unless($request->user()?->can('personnel-payroll.disburse') === true, 403, 'Anda tidak memiliki izin mengeksekusi pembayaran payroll.');
        $batch = $service->beginExecution($batch, $request->user());

        return response()->json([
            'data' => new PayrollBatchResource($batch->load(['disbursements.personnel:id,full_name', 'createdBy:id,name', 'approvedBy:id,name', 'executedBy:id,name'])),
            'message' => 'Eksekusi pembayaran payroll dimulai.',
        ]);
    }
}
