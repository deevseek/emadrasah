<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1\Hrd;

use App\Http\Controllers\Api\Mobile\V1\Concerns\Paginates;
use App\Http\Requests\Hrd\HrDecisionRequest;
use App\Http\Requests\Hrd\StoreCashAdvanceRequest;
use App\Http\Resources\Mobile\CashAdvanceResource;
use App\Models\Personnel;
use App\Models\PersonnelCashAdvance;
use App\Services\Hrd\CashAdvanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

final class CashAdvanceController
{
    use Paginates;

    public function index(Request $request): JsonResponse
    {
        abort_unless(
            $request->user()?->can('personnel-cash-advance.view') === true || $request->user()?->can('personnel-cash-advance.view-own') === true,
            403,
            'Anda tidak memiliki izin melihat kasbon.'
        );

        $query = PersonnelCashAdvance::query()->with(['personnel:id,full_name', 'payments']);
        if ($request->user()?->can('personnel-cash-advance.view') !== true) {
            $query->where('personnel_id', $request->user()->personnel?->id ?? 0);
        }
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('date_from')) {
            $query->whereDate('request_date', '>=', $request->query('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->whereDate('request_date', '<=', $request->query('date_to'));
        }

        return response()->json($this->paginated($query->latest('request_date'), $request, CashAdvanceResource::class));
    }

    public function store(StoreCashAdvanceRequest $request, CashAdvanceService $service): JsonResponse
    {
        $key = $request->header('Idempotency-Key');
        if ($key) {
            $fingerprint = hash('sha256', json_encode($request->validated()));
            $stored = Cache::get('kasbon:idem:'.hash('sha256', $key));
            if (is_array($stored) && ($stored['fingerprint'] ?? null) === $fingerprint) {
                $existing = PersonnelCashAdvance::findOrFail($stored['id']);
                return response()->json([
                    'data' => new CashAdvanceResource($existing->load('personnel:id,full_name', 'payments')),
                    'message' => 'Permintaan kasbon telah diproses sebelumnya.',
                    'meta' => ['idempotent_replay' => true],
                ]);
            }
            if (is_array($stored)) {
                throw ValidationException::withMessages(['idempotency_key' => 'Key idempotency telah digunakan untuk permintaan lain.']);
            }
        }

        $data = $request->validated();
        $personnel = ($request->user()?->can('personnel-cash-advance.create') === true && ! empty($data['personnel_id']))
            ? Personnel::findOrFail((int) $data['personnel_id'])
            : $request->user()->personnel;
        abort_if($personnel === null, 403, 'Akun belum terhubung dengan data personalia aktif.');

        $advance = PersonnelCashAdvance::create([
            'personnel_id' => $personnel->id,
            'cash_advance_number' => 'KB-'.now()->format('YmdHis').'-'.$personnel->id,
            'request_date' => today(),
            'amount' => $data['amount'],
            'remaining_amount' => $data['amount'],
            'installment_amount' => $data['installment_amount'],
            'installment_type' => 'fixed',
            'reason' => $data['reason'],
            'note' => $data['note'] ?? null,
            'status' => 'pending',
            'created_by' => $request->user()->id,
        ]);
        activity('hrd')->causedBy($request->user())->performedOn($advance)->log('Kasbon dibuat melalui mobile.');

        if ($key) {
            Cache::put('kasbon:idem:'.hash('sha256', $key), [
                'id' => $advance->id,
                'fingerprint' => hash('sha256', json_encode($data)),
            ], now()->addDay());
        }

        return response()->json([
            'data' => new CashAdvanceResource($advance->load('personnel:id,full_name', 'payments')),
            'message' => 'Kasbon berhasil diajukan.',
            'meta' => ['idempotent_replay' => false],
        ], 201);
    }

    public function approve(PersonnelCashAdvance $advance, Request $request, CashAdvanceService $service): JsonResponse
    {
        abort_unless($request->user()?->can('personnel-cash-advance.approve') === true, 403, 'Anda tidak memiliki izin memutuskan kasbon.');
        $service->transition($advance, 'approve', $request->user());

        return response()->json(['message' => 'Kasbon disetujui.']);
    }

    public function reject(PersonnelCashAdvance $advance, HrDecisionRequest $request, CashAdvanceService $service): JsonResponse
    {
        abort_unless($request->user()?->can('personnel-cash-advance.approve') === true, 403, 'Anda tidak memiliki izin memutuskan kasbon.');
        $service->transition($advance, 'reject', $request->user());

        return response()->json(['message' => 'Kasbon ditolak.']);
    }

    public function disburse(PersonnelCashAdvance $advance, Request $request, CashAdvanceService $service): JsonResponse
    {
        abort_unless($request->user()?->can('personnel-cash-advance.disburse') === true, 403, 'Anda tidak memiliki izin mencairkan kasbon.');
        $service->transition($advance, 'disburse', $request->user());

        return response()->json(['message' => 'Kasbon dicairkan.']);
    }

    public function payment(PersonnelCashAdvance $advance, Request $request, CashAdvanceService $service): JsonResponse
    {
        abort_unless($request->user()?->can('personnel-cash-advance.payment') === true, 403, 'Anda tidak memiliki izin mencatat pembayaran kasbon.');
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:1'],
            'method' => ['required', 'in:manual_cash,manual_transfer'],
        ]);
        $service->pay($advance, (float) $data['amount'], $data['method'], $request->user());

        return response()->json(['message' => 'Pembayaran kasbon dicatat.']);
    }
}
