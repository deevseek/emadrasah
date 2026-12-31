<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1\Finance;

use App\Http\Controllers\Api\Mobile\V1\Concerns\Paginates;
use App\Http\Requests\Finance\PaymentRequest;
use App\Http\Resources\Mobile\PaymentResource;
use App\Models\Finance\StudentInvoice;
use App\Models\Finance\StudentPayment;
use App\Services\Finance\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

final class PaymentController
{
    use Paginates;

    public function index(Request $request): JsonResponse
    {
        $query = StudentPayment::query()
            ->with(['student', 'invoice', 'creator']);

        foreach (['student_id', 'invoice_id'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, $request->integer($field));
            }
        }
        foreach (['payment_method', 'status', 'source'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, $request->query($field));
            }
        }
        if ($request->filled('date_from')) {
            $query->whereDate('paid_at', '>=', $request->query('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->whereDate('paid_at', '<=', $request->query('date_to'));
        }
        if ($request->filled('classroom_id')) {
            $query->whereHas('student.activeClassroomMembership', fn ($q) => $q->where('classroom_id', $request->integer('classroom_id')));
        }
        if ($request->filled('academic_year_id')) {
            $query->whereHas('invoice.academicYear', fn ($q) => $q->where('id', $request->integer('academic_year_id')));
        }
        if ($request->filled('semester_id')) {
            $query->whereHas('invoice.semester', fn ($q) => $q->where('id', $request->integer('semester_id')));
        }
        if ($request->filled('search')) {
            $search = (string) $request->query('search');
            $query->where(function ($q) use ($search): void {
                $q->where('payment_number', 'like', "%{$search}%")
                    ->orWhereHas('invoice', fn ($i) => $i->where('invoice_number', 'like', "%{$search}%"))
                    ->orWhereHas('student', fn ($s) => $s->where('full_name', 'like', "%{$search}%"));
            });
        }

        $sort = in_array($request->query('sort'), ['paid_at', 'amount', 'payment_number'], true)
            ? (string) $request->query('sort')
            : 'paid_at';
        $direction = $request->query('direction') === 'desc' ? 'desc' : 'asc';

        return response()->json($this->paginated($query->orderBy($sort, $direction), $request, PaymentResource::class));
    }

    public function show(StudentPayment $payment): JsonResponse
    {
        $payment->load(['student', 'invoice', 'creator']);

        return response()->json([
            'data' => new PaymentResource($payment),
            'message' => 'Detail pembayaran dimuat.',
        ]);
    }

    public function store(PaymentRequest $request, PaymentService $service): JsonResponse
    {
        $invoice = StudentInvoice::findOrFail($request->integer('invoice_id'));
        $key = $request->header('Idempotency-Key');
        $cacheKey = $key === null ? null : 'payment:manual:'.hash('sha256', $key.'|'.json_encode($request->validated()));

        if ($cacheKey !== null && Cache::has($cacheKey)) {
            return response()->json([
                'data' => new PaymentResource(Cache::get($cacheKey)),
                'idempotent' => true,
                'message' => 'Hasil pembayaran dari permintaan yang sama diambil dari cache.',
            ]);
        }

        if ($request->filled('bank_reference')) {
            $existing = StudentPayment::query()->where('bank_reference', $request->query('bank_reference'))->first();
            if ($existing !== null) {
                if ($existing->invoice_id === $invoice->id && (float) $existing->amount === (float) $request->validated()['amount']) {
                    if ($cacheKey !== null) {
                        Cache::put($cacheKey, $existing, now()->addHour());
                    }

                    return response()->json([
                        'data' => new PaymentResource($existing),
                        'idempotent' => true,
                        'message' => 'Pembayaran dengan referensi bank yang sama sudah tercatat.',
                    ]);
                }

                throw ValidationException::withMessages(['bank_reference' => 'Referensi bank telah digunakan untuk pembayaran lain.']);
            }
        }

        $payment = $service->record($invoice, $request->validated(), $request->user()->id);

        if ($cacheKey !== null) {
            Cache::put($cacheKey, $payment, now()->addHour());
        }

        return response()->json([
            'data' => new PaymentResource($payment),
            'message' => 'Pembayaran berhasil dicatat.',
        ]);
    }
}