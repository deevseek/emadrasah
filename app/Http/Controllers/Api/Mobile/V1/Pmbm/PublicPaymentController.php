<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1\Pmbm;

use App\Http\Controllers\Controller;
use App\Http\Resources\Mobile\PmbmPaymentResource;
use App\Models\Pmbm\PmbmApplicant;
use App\Models\Pmbm\PmbmPayment;
use App\Models\Pmbm\PmbmSetting;
use App\Services\Pmbm\PmbmPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

final class PublicPaymentController extends Controller
{
    public function index(Request $request, string $token): JsonResponse
    {
        $applicant = PmbmApplicant::query()->where('public_token', $token)->firstOrFail();
        $query = $applicant->payments()->with(['receiver', 'verifier']);

        foreach (['status', 'payment_stage', 'payment_method'] as $field) {
            if ($request->filled($field)) $query->where($field, $request->query($field));
        }
        if ($request->filled('date_from')) $query->whereDate('paid_at', '>=', $request->query('date_from'));
        if ($request->filled('date_to')) $query->whereDate('paid_at', '<=', $request->query('date_to'));
        if ($request->filled('search')) {
            $search = (string) $request->query('search');
            $query->where(function ($inner) use ($search): void {
                $inner->where('reference_number', 'like', "%{$search}%");
            });
        }

        $perPage = max(1, min((int) $request->integer('per_page', 20), 100));
        $result = $query->orderByDesc('id')->paginate($perPage, ['*'], 'page', max(1, (int) $request->integer('page', 1)));

        return response()->json([
            'data' => PmbmPaymentResource::collection($result->getCollection())->resolve(),
            'meta' => ['pagination' => [
                'current_page' => $result->currentPage(),
                'per_page' => $result->perPage(),
                'total' => $result->total(),
                'last_page' => $result->lastPage(),
                'from' => (($result->currentPage() - 1) * $result->perPage()) + 1,
                'to' => min(($result->currentPage() * $result->perPage()), $result->total()),
            ]],
            'message' => 'Daftar pembayaran dimuat.',
        ]);
    }

    public function store(Request $request, string $token, PmbmPaymentService $payments): JsonResponse
    {
        $applicant = PmbmApplicant::query()->where('public_token', $token)->firstOrFail();
        $data = $request->validate([
            'payment_stage' => ['required', 'in:initial,registration'],
            'amount' => ['required', 'numeric', 'min:1', 'max:999999999999.99'],
            'payment_method' => ['required', 'string', 'max:40'],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'paid_at' => ['required', 'date', 'before_or_equal:now'],
            'proof' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);

        $setting = PmbmSetting::query()->where('academic_year_id', $applicant->academic_year_id)->firstOrFail();
        $allowed = $setting->allowed_payment_methods ?? ['bank_transfer', 'virtual_account'];
        if (! in_array($data['payment_method'], $allowed, true)) {
            throw ValidationException::withMessages(['payment_method' => 'Metode pembayaran tidak tersedia.']);
        }
        if ($setting->payment_proof_required && ! $request->hasFile('proof')) {
            throw ValidationException::withMessages(['proof' => 'Bukti pembayaran wajib diunggah.']);
        }

        $key = $request->header('Idempotency-Key');
        if ($key !== null) {
            $payloadHash = hash('sha256', json_encode($data));
            $idempotencyKey = 'pmbm:public:payment:'.$applicant->id.':'.hash('sha256', $key);
            if (Cache::has($idempotencyKey)) {
                $cached = Cache::get($idempotencyKey);
                if (($cached['hash'] ?? null) !== $payloadHash) {
                    throw ValidationException::withMessages(['idempotency_key' => 'Key idempotency telah digunakan untuk pembayaran lain.']);
                }

                return response()->json([
                    'data' => new PmbmPaymentResource(PmbmPayment::query()->findOrFail($cached['id'])),
                    'idempotent' => true,
                    'message' => 'Hasil pembayaran dari permintaan yang sama diambil dari cache.',
                ]);
            }
        }

        if (($data['reference_number'] ?? null) !== null) {
            $existing = PmbmPayment::query()->where('pmbm_applicant_id', $applicant->id)->where('reference_number', $data['reference_number'])->first();
            if ($existing !== null) {
                $same = (string) $existing->amount === (string) $data['amount']
                    && $existing->payment_method === $data['payment_method']
                    && $existing->payment_stage->value === $data['payment_stage'];
                if ($same) {
                    if ($key !== null) Cache::put($idempotencyKey, ['hash' => $payloadHash, 'id' => $existing->id], now()->addHour());
                    return response()->json([
                        'data' => new PmbmPaymentResource($existing),
                        'idempotent' => true,
                        'message' => 'Pembayaran dengan referensi yang sama sudah tercatat.',
                    ]);
                }

                throw ValidationException::withMessages(['reference_number' => 'Referensi pembayaran telah digunakan untuk transaksi lain.']);
            }
        }

        $payment = $payments->record($applicant, $data, null);
        if ($key !== null) Cache::put($idempotencyKey, ['hash' => $payloadHash, 'id' => $payment->id], now()->addHour());

        return response()->json([
            'data' => new PmbmPaymentResource($payment->load(['receiver', 'verifier'])),
            'message' => 'Bukti pembayaran berhasil dikirim dan menunggu verifikasi panitia.',
        ], 201);
    }
}