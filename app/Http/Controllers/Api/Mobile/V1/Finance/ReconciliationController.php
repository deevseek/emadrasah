<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1\Finance;

use App\Http\Controllers\Api\Mobile\V1\Concerns\Paginates;
use App\Http\Resources\Mobile\PaymentResource;
use App\Http\Resources\Mobile\ReconciliationResource;
use App\Models\Bank\BankTransaction;
use App\Models\Finance\StudentPayment;
use App\Services\Finance\BriReconciliationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class ReconciliationController
{
    use Paginates;

    public function index(Request $request): JsonResponse
    {
        $query = BankTransaction::query();

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('transaction_type')) {
            $query->where('transaction_type', $request->query('transaction_type'));
        }
        if ($request->filled('provider')) {
            $query->where('provider', $request->query('provider'));
        }
        if ($request->filled('date_from')) {
            $query->whereDate('occurred_at', '>=', $request->query('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->whereDate('occurred_at', '<=', $request->query('date_to'));
        }
        if ($request->filled('search')) {
            $search = (string) $request->query('search');
            $query->where(function ($q) use ($search): void {
                $q->where('provider_reference', 'like', "%{$search}%")
                    ->orWhere('partner_reference', 'like', "%{$search}%")
                    ->orWhere('external_id', 'like', "%{$search}%")
                    ->orWhere('request_reference', 'like', "%{$search}%");
            });
        }

        $sort = in_array($request->query('sort'), ['occurred_at', 'amount', 'status'], true)
            ? (string) $request->query('sort')
            : 'occurred_at';
        $direction = $request->query('direction') === 'desc' ? 'desc' : 'asc';

        return response()->json($this->paginated($query->orderBy($sort, $direction), $request, ReconciliationResource::class));
    }

    public function show(BankTransaction $transaction): JsonResponse
    {
        return response()->json([
            'data' => new ReconciliationResource($transaction),
            'message' => 'Detail transaksi BRI dimuat.',
        ]);
    }

    public function reconcile(Request $request, BankTransaction $transaction, BriReconciliationService $service): JsonResponse
    {
        return $this->reconcileTransaction($transaction, $request, $service);
    }

    public function reconcileByPayload(Request $request, BriReconciliationService $service): JsonResponse
    {
        $id = (int) $request->integer('transaction_id');
        if ($id <= 0) {
            throw ValidationException::withMessages(['transaction_id' => 'ID transaksi BRI wajib diisi.']);
        }

        return $this->reconcileTransaction(BankTransaction::findOrFail($id), $request, $service);
    }

    private function reconcileTransaction(BankTransaction $transaction, Request $request, BriReconciliationService $service): JsonResponse
    {
        $payment = $service->reconcile($transaction, $request->user()->id);
        $transaction->refresh();

        $data = (new ReconciliationResource($transaction))->resolve();
        $data['payment'] = new PaymentResource($payment);
        $data['payment_number'] = $payment->payment_number;

        return response()->json([
            'data' => $data,
            'message' => 'Transaksi BRI berhasil direkonsiliasi.',
        ]);
    }
}