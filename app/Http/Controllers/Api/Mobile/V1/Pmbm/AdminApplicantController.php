<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1\Pmbm;

use App\Http\Controllers\Controller;
use App\Http\Resources\Mobile\PmbmApplicantResource;
use App\Http\Resources\Mobile\PmbmDocumentResource;
use App\Http\Resources\Mobile\PmbmPaymentResource;
use App\Http\Resources\Mobile\PmbmStatusHistoryResource;
use App\Models\Pmbm\PmbmApplicant;
use App\Models\Pmbm\PmbmApplicantDocument;
use App\Models\Pmbm\PmbmPayment;
use App\Models\Pmbm\PmbmSetting;
use App\Services\Pmbm\PmbmPaymentService;
use App\Services\Pmbm\PmbmRegistrationService;
use App\Services\Pmbm\PmbmWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class AdminApplicantController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()?->can('pmbm.applicant.view'), 403, 'Anda tidak memiliki izin melihat pendaftar.');
        $query = PmbmApplicant::query()->with(['academicYear', 'period', 'decision', 'fitting', 'interview', 'childInterview', 'observation']);

        if ($request->filled('academic_year_id')) $query->where('academic_year_id', $request->integer('academic_year_id'));
        if ($request->filled('period_id')) $query->where('pmbm_period_id', $request->integer('period_id'));
        if ($request->filled('status')) $query->where('status', $request->query('status'));
        if ($request->filled('source')) $query->where('registration_source', $request->query('source'));
        if ($request->filled('gender')) $query->where('gender', $request->query('gender'));
        if ($request->filled('date_from')) $query->whereDate('submitted_at', '>=', $request->query('date_from'));
        if ($request->filled('date_to')) $query->whereDate('submitted_at', '<=', $request->query('date_to'));
        if ($request->filled('search')) {
            $search = (string) $request->query('search');
            $query->where(function ($inner) use ($search): void {
                $inner->where('registration_number', 'like', "%{$search}%")
                    ->orWhere('full_name', 'like', "%{$search}%")
                    ->orWhere('nik', 'like', "%{$search}%")
                    ->orWhere('nisn', 'like', "%{$search}%");
            });
        }

        $sort = in_array($request->query('sort'), ['submitted_at', 'full_name', 'registration_number', 'created_at'], true)
            ? (string) $request->query('sort')
            : 'submitted_at';
        $direction = $request->query('direction') === 'asc' ? 'asc' : 'desc';
        $perPage = max(1, min((int) $request->integer('per_page', 20), 100));
        $result = $query->orderBy($sort, $direction)->paginate($perPage, ['*'], 'page', max(1, (int) $request->integer('page', 1)));

        return response()->json([
            'data' => PmbmApplicantResource::collection($result->getCollection())->resolve(),
            'meta' => ['pagination' => [
                'current_page' => $result->currentPage(),
                'per_page' => $result->perPage(),
                'total' => $result->total(),
                'last_page' => $result->lastPage(),
                'from' => (($result->currentPage() - 1) * $result->perPage()) + 1,
                'to' => min($result->currentPage() * $result->perPage(), $result->total()),
            ]],
            'message' => 'Daftar pendaftar dimuat.',
        ]);
    }

    public function show(Request $request, PmbmApplicant $applicant): JsonResponse
    {
        abort_unless($request->user()?->can('pmbm.applicant.view'), 403, 'Anda tidak memiliki izin melihat pendaftar.');
        $this->present($applicant, $request->user()->can('pmbm.applicant.view-sensitive'));

        return response()->json(['data' => new PmbmApplicantResource($applicant), 'message' => 'Detail pendaftar dimuat.']);
    }

    public function history(Request $request, PmbmApplicant $applicant): JsonResponse
    {
        abort_unless($request->user()?->can('pmbm.applicant.view'), 403, 'Anda tidak memiliki izin melihat pendaftar.');
        $histories = $applicant->histories()->with('changedBy')->orderBy('created_at')->get();

        return response()->json([
            'data' => PmbmStatusHistoryResource::collection($histories)->resolve(),
            'message' => 'Riwayat status dimuat.',
        ]);
    }

    public function workflow(Request $request, PmbmApplicant $applicant): JsonResponse
    {
        abort_unless($request->user()?->can('pmbm.applicant.view'), 403, 'Anda tidak memiliki izin melihat pendaftar.');
        $this->present($applicant, $request->user()->can('pmbm.applicant.view-sensitive'));

        return response()->json([
            'data' => new PmbmApplicantResource($applicant),
            'message' => 'Alur kerja pendaftar dimuat.',
        ]);
    }

    public function verifyDocument(Request $request, PmbmApplicant $applicant, PmbmApplicantDocument $document, PmbmRegistrationService $service): JsonResponse
    {
        abort_unless($request->user()?->can('pmbm.document.verify'), 403, 'Anda tidak memiliki izin memverifikasi dokumen.');
        $data = $request->validate([
            'status' => ['required', 'in:valid,invalid,revision_required,needs_revision,rejected'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        $service->verifyDocument($applicant, $document, $data['status'], $data['note'] ?? null, $request->user());
        $this->present($applicant, $request->user()->can('pmbm.applicant.view-sensitive'));

        return response()->json(['data' => new PmbmApplicantResource($applicant), 'message' => 'Status dokumen diperbarui.']);
    }

    public function finalizeVerification(Request $request, PmbmApplicant $applicant, PmbmRegistrationService $service): JsonResponse
    {
        abort_unless($request->user()?->can('pmbm.document.verify'), 403, 'Anda tidak memiliki izin memverifikasi dokumen.');
        $data = $request->validate(['note' => ['nullable', 'string', 'max:2000']]);
        $service->finalizeVerification($applicant, $request->user(), $data['note'] ?? null);
        $this->present($applicant, $request->user()->can('pmbm.applicant.view-sensitive'));

        return response()->json(['data' => new PmbmApplicantResource($applicant), 'message' => 'Berkas dinyatakan terverifikasi.']);
    }

    public function scheduleFitting(Request $request, PmbmApplicant $applicant, PmbmWorkflowService $service): JsonResponse
    {
        abort_unless($request->user()?->can('pmbm.fitting.manage'), 403, 'Anda tidak memiliki izin mengelola fitting.');
        $data = $request->validate([
            'scheduled_at' => ['required', 'date'],
            'location' => ['nullable', 'string', 'max:255'],
            'officer_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);
        $service->scheduleFitting($applicant, $data, $request->user());
        $this->present($applicant, $request->user()->can('pmbm.applicant.view-sensitive'));

        return response()->json(['data' => new PmbmApplicantResource($applicant), 'message' => 'Jadwal fitting disimpan.']);
    }

    public function completeFitting(Request $request, PmbmApplicant $applicant, PmbmWorkflowService $service): JsonResponse
    {
        abort_unless($request->user()?->can('pmbm.fitting.manage'), 403, 'Anda tidak memiliki izin mengelola fitting.');
        $data = $request->validate([
            'shirt_size' => ['required', 'string', 'max:30'],
            'bottom_size' => ['nullable', 'string', 'max:30'],
            'hijab_size' => ['nullable', 'string', 'max:30'],
            'shoe_size' => ['nullable', 'string', 'max:30'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        $service->completeFitting($applicant, $data, $request->user());
        $this->present($applicant, $request->user()->can('pmbm.applicant.view-sensitive'));

        return response()->json(['data' => new PmbmApplicantResource($applicant), 'message' => 'Fitting diselesaikan.']);
    }

    public function scheduleInterview(Request $request, PmbmApplicant $applicant, PmbmWorkflowService $service): JsonResponse
    {
        abort_unless($request->user()?->can('pmbm.interview.manage'), 403, 'Anda tidak memiliki izin mengelola wawancara.');
        $data = $request->validate([
            'scheduled_at' => ['required', 'date'],
            'interviewer_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);
        $service->scheduleInterview($applicant, $data, $request->user());
        $this->present($applicant, $request->user()->can('pmbm.applicant.view-sensitive'));

        return response()->json(['data' => new PmbmApplicantResource($applicant), 'message' => 'Jadwal wawancara disimpan.']);
    }

    public function completeInterview(Request $request, PmbmApplicant $applicant, PmbmWorkflowService $service): JsonResponse
    {
        abort_unless($request->user()?->can('pmbm.interview.manage'), 403, 'Anda tidak memiliki izin mengelola wawancara.');
        $data = $request->validate([
            'answers' => ['nullable', 'array'],
            'answers.*' => ['nullable', 'string', 'max:2000'],
            'summary' => ['nullable', 'string', 'max:2000'],
            'public_note' => ['nullable', 'string', 'max:1000'],
            'internal_note' => ['nullable', 'string', 'max:2000'],
        ]);
        $service->completeInterview($applicant, $data, $request->user());
        $this->present($applicant, $request->user()->can('pmbm.applicant.view-sensitive'));

        return response()->json(['data' => new PmbmApplicantResource($applicant), 'message' => 'Wawancara diselesaikan.']);
    }

    public function scheduleChildInterview(Request $request, PmbmApplicant $applicant, PmbmWorkflowService $service): JsonResponse
    {
        abort_unless($request->user()?->can('pmbm.interview.manage'), 403, 'Anda tidak memiliki izin mengelola wawancara.');
        $data = $request->validate([
            'scheduled_at' => ['required', 'date'],
            'interviewer_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);
        $service->scheduleChildInterview($applicant, $data, $request->user());
        $this->present($applicant, $request->user()->can('pmbm.applicant.view-sensitive'));

        return response()->json(['data' => new PmbmApplicantResource($applicant), 'message' => 'Jadwal wawancara anak disimpan.']);
    }

    public function completeChildInterview(Request $request, PmbmApplicant $applicant, PmbmWorkflowService $service): JsonResponse
    {
        abort_unless($request->user()?->can('pmbm.interview.manage'), 403, 'Anda tidak memiliki izin mengelola wawancara.');
        $data = $request->validate([
            'summary' => ['nullable', 'string', 'max:2000'],
            'public_note' => ['nullable', 'string', 'max:1000'],
            'internal_note' => ['nullable', 'string', 'max:2000'],
        ]);
        $service->completeChildInterview($applicant, $data, $request->user());
        $this->present($applicant, $request->user()->can('pmbm.applicant.view-sensitive'));

        return response()->json(['data' => new PmbmApplicantResource($applicant), 'message' => 'Wawancara anak diselesaikan.']);
    }

    public function scheduleObservation(Request $request, PmbmApplicant $applicant, PmbmWorkflowService $service): JsonResponse
    {
        abort_unless($request->user()?->can('pmbm.observation.manage'), 403, 'Anda tidak memiliki izin mengelola observasi.');
        $data = $request->validate([
            'scheduled_at' => ['required', 'date'],
            'observer_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);
        $service->scheduleObservation($applicant, $data, $request->user());
        $this->present($applicant, $request->user()->can('pmbm.applicant.view-sensitive'));

        return response()->json(['data' => new PmbmApplicantResource($applicant), 'message' => 'Jadwal observasi disimpan.']);
    }

    public function completeObservation(Request $request, PmbmApplicant $applicant, PmbmWorkflowService $service): JsonResponse
    {
        abort_unless($request->user()?->can('pmbm.observation.manage'), 403, 'Anda tidak memiliki izin mengelola observasi.');
        $data = $request->validate([
            'result' => ['nullable', 'in:ready,needs_support,follow_up_required,READY,NEEDS_SUPPORT,FOLLOW_UP_REQUIRED'],
            'recommendation' => ['nullable', 'in:ready,needs_support,follow_up_required,READY,NEEDS_SUPPORT,FOLLOW_UP_REQUIRED'],
            'summary' => ['nullable', 'string', 'max:2000'],
            'internal_note' => ['nullable', 'string', 'max:2000'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        $value = $data['result'] ?? $data['recommendation'] ?? null;
        abort_if($value === null, 422, 'Hasil observasi wajib diisi.');
        $data['recommendation'] = strtolower($value);
        unset($data['result']);
        $service->completeObservation($applicant, $data, $request->user());
        $this->present($applicant, $request->user()->can('pmbm.applicant.view-sensitive'));

        return response()->json(['data' => new PmbmApplicantResource($applicant), 'message' => 'Observasi diselesaikan.']);
    }

    public function recommendDecision(Request $request, PmbmApplicant $applicant, PmbmWorkflowService $service): JsonResponse
    {
        abort_unless($request->user()?->can('pmbm.decision.approve'), 403, 'Anda tidak memiliki izin menetapkan keputusan.');
        $data = $request->validate([
            'decision' => ['required', 'in:accepted,waitlisted,rejected'],
            'public_note' => ['nullable', 'string', 'max:1000'],
            'internal_note' => ['nullable', 'string', 'max:2000'],
        ]);
        $service->recommendDecision($applicant, [
            'decision' => $data['decision'],
            'public_note' => $data['public_note'] ?? null,
            'internal_note' => $data['internal_note'] ?? null,
        ], $request->user());
        $this->present($applicant, $request->user()->can('pmbm.applicant.view-sensitive'));

        return response()->json(['data' => new PmbmApplicantResource($applicant), 'message' => 'Rekomendasi keputusan disimpan.']);
    }

    public function approveDecision(Request $request, PmbmApplicant $applicant, PmbmWorkflowService $service): JsonResponse
    {
        abort_unless($request->user()?->can('pmbm.decision.approve'), 403, 'Anda tidak memiliki izin menyetujui keputusan.');
        $service->approveDecision($applicant, $request->user());
        $this->present($applicant, $request->user()->can('pmbm.applicant.view-sensitive'));

        return response()->json(['data' => new PmbmApplicantResource($applicant), 'message' => 'Keputusan disahkan.']);
    }

    public function publishDecision(Request $request, PmbmApplicant $applicant, PmbmWorkflowService $service): JsonResponse
    {
        abort_unless($request->user()?->can('pmbm.decision.approve'), 403, 'Anda tidak memiliki izin mempublikasikan keputusan.');
        $service->publishDecision($applicant, $request->user());
        $this->present($applicant, $request->user()->can('pmbm.applicant.view-sensitive'));

        return response()->json(['data' => new PmbmApplicantResource($applicant), 'message' => 'Hasil penerimaan dipublikasikan.']);
    }

    public function promoteWaitlist(Request $request, PmbmApplicant $applicant, PmbmWorkflowService $service): JsonResponse
    {
        abort_unless($request->user()?->can('pmbm.decision.approve'), 403, 'Anda tidak memiliki izin mempromosikan pendaftar cadangan.');
        $data = $request->validate(['promotion_reason' => ['required', 'string', 'max:1000']]);
        $service->promoteWaitlist($applicant, $data['promotion_reason'], $request->user());
        $this->present($applicant, $request->user()->can('pmbm.applicant.view-sensitive'));

        return response()->json(['data' => new PmbmApplicantResource($applicant), 'message' => 'Pendaftar cadangan dipromosikan.']);
    }

    public function enroll(Request $request, PmbmApplicant $applicant, PmbmRegistrationService $service): JsonResponse
    {
        abort_unless($request->user()?->can('pmbm.enrollment.convert'), 403, 'Anda tidak memiliki izin mengonversi pendaftar.');
        $student = $service->enroll($applicant, $request->user());
        $this->present($applicant->refresh(), $request->user()->can('pmbm.applicant.view-sensitive'));

        return response()->json([
            'data' => ['applicant' => new PmbmApplicantResource($applicant->refresh()), 'student_id' => $student->id],
            'message' => 'Calon murid berhasil dikonversi menjadi siswa.',
        ]);
    }

    public function payments(Request $request, PmbmApplicant $applicant): JsonResponse
    {
        abort_unless($request->user()?->can('pmbm.payment.view'), 403, 'Anda tidak memiliki izin melihat pembayaran.');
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
        $result = $query->orderByDesc('id')->paginate(max(1, min((int) $request->integer('per_page', 20), 100)), ['*'], 'page', max(1, (int) $request->integer('page', 1)));

        return response()->json([
            'data' => PmbmPaymentResource::collection($result->getCollection())->resolve(),
            'meta' => ['pagination' => [
                'current_page' => $result->currentPage(),
                'per_page' => $result->perPage(),
                'total' => $result->total(),
                'last_page' => $result->lastPage(),
                'from' => (($result->currentPage() - 1) * $result->perPage()) + 1,
                'to' => min($result->currentPage() * $result->perPage(), $result->total()),
            ]],
            'message' => 'Daftar pembayaran dimuat.',
        ]);
    }

    public function storePayment(Request $request, PmbmApplicant $applicant, PmbmPaymentService $service): JsonResponse
    {
        abort_unless($request->user()?->can('pmbm.payment.record'), 403, 'Anda tidak memiliki izin mencatat pembayaran.');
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
            $idempotencyKey = 'pmbm:admin:payment:'.$applicant->id.':'.hash('sha256', $key);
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

        $payment = $service->record($applicant, $data, $request->user());
        if ($key !== null) Cache::put($idempotencyKey, ['hash' => $payloadHash, 'id' => $payment->id], now()->addHour());

        return response()->json(['data' => new PmbmPaymentResource($payment->load(['receiver', 'verifier'])), 'message' => 'Pembayaran dicatat untuk verifikasi.'], 201);
    }

    public function verifyPayment(Request $request, PmbmApplicant $applicant, PmbmPayment $payment, PmbmPaymentService $service): JsonResponse
    {
        abort_unless($request->user()?->can('pmbm.payment.verify'), 403, 'Anda tidak memiliki izin memverifikasi pembayaran.');
        $data = $request->validate([
            'approved' => ['required', 'boolean'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        $service->verify($applicant, $payment, (bool) $data['approved'], $data['note'] ?? null, $request->user());
        $payment->refresh()->load(['receiver', 'verifier']);

        return response()->json([
            'data' => ['payment' => new PmbmPaymentResource($payment), 'applicant_id' => $applicant->id],
            'message' => 'Pembayaran diputuskan.',
        ]);
    }

    public function proof(Request $request, PmbmApplicant $applicant, PmbmPayment $payment): Response
    {
        abort_unless($request->user()?->can('pmbm.payment.view'), 403, 'Anda tidak memiliki izin melihat pembayaran.');
        abort_unless($payment->applicant_id === $applicant->id && $payment->proof_path, 404);
        abort_unless(Storage::disk('local')->exists($payment->proof_path), 404);

        return Storage::disk('local')->download($payment->proof_path, 'bukti-pembayaran-'.$payment->id.'.pdf');
    }

    public function documents(Request $request, PmbmApplicant $applicant): JsonResponse
    {
        abort_unless($request->user()?->can('pmbm.document.view'), 403, 'Anda tidak memiliki izin melihat dokumen.');
        $documents = $applicant->documents()->with('verifiedBy')->latest('version')->get();

        return response()->json(['data' => PmbmDocumentResource::collection($documents)->resolve(), 'message' => 'Daftar dokumen dimuat.']);
    }

    public function uploadDocument(Request $request, PmbmApplicant $applicant, PmbmRegistrationService $service): JsonResponse
    {
        abort_unless($request->user()?->can('pmbm.document.view') || $request->user()?->can('pmbm.applicant.update'), 403, 'Anda tidak memiliki izin mengunggah dokumen.');
        $data = $request->validate([
            'document' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'document_type' => ['required', 'string', 'alpha_dash', 'max:100'],
        ]);
        $document = $service->replaceDocument($applicant, $data['document_type'], $request->file('document'));
        $document->load('verifiedBy');

        return response()->json(['data' => new PmbmDocumentResource($document), 'message' => 'Dokumen berhasil diunggah.'], 201);
    }

    public function replaceDocument(Request $request, PmbmApplicant $applicant, PmbmApplicantDocument $document, PmbmRegistrationService $service): JsonResponse
    {
        abort_unless($request->user()?->can('pmbm.document.view') || $request->user()?->can('pmbm.applicant.update'), 403, 'Anda tidak memiliki izin mengganti dokumen.');
        abort_unless($document->applicant_id === $applicant->id, 404);
        $data = $request->validate(['document' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120']]);
        $updated = $service->replaceDocument($applicant, $document->document_type, $request->file('document'));
        $updated->load('verifiedBy');

        return response()->json(['data' => new PmbmDocumentResource($updated), 'message' => 'Dokumen diganti.'], 201);
    }

    public function deleteDocument(Request $request, PmbmApplicant $applicant, PmbmApplicantDocument $document): Response
    {
        abort_unless($request->user()?->can('pmbm.document.view'), 403, 'Anda tidak memiliki izin menghapus dokumen.');
        abort_unless($document->applicant_id === $applicant->id, 404);
        if (in_array($document->status, ['valid', 'verified'], true)) {
            throw ValidationException::withMessages(['document' => 'Dokumen terverifikasi tidak dapat dihapus.']);
        }
        DB::transaction(function () use ($document): void {
            $path = $document->path;
            $document->delete();
            if ($path !== null && Storage::disk('local')->exists($path)) Storage::disk('local')->delete($path);
        });

        return response()->json(['message' => 'Dokumen dihapus.']);
    }

    public function downloadDocument(Request $request, PmbmApplicant $applicant, PmbmApplicantDocument $document)
    {
        abort_unless($request->user()?->can('pmbm.document.view'), 403, 'Anda tidak memiliki izin melihat dokumen.');
        abort_unless($document->applicant_id === $applicant->id, 404);
        abort_unless(Storage::disk('local')->exists($document->path), 404);

        return Storage::disk('local')->download($document->path, $document->original_name);
    }

    public function previewDocument(Request $request, PmbmApplicant $applicant, PmbmApplicantDocument $document): Response
    {
        abort_unless($request->user()?->can('pmbm.document.view'), 403, 'Anda tidak memiliki izin melihat dokumen.');
        abort_unless($document->applicant_id === $applicant->id, 404);
        abort_unless(Storage::disk('local')->exists($document->path), 404);

        $mime = match (Storage::disk('local')->mimeType($document->path)) {
            'application/pdf' => 'application/pdf',
            'image/jpeg' => 'image/jpeg',
            'image/png' => 'image/png',
            default => abort(415),
        };

        return response()->file(Storage::disk('local')->path($document->path), [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="'.$document->original_name.'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function present(PmbmApplicant $applicant, bool $sensitive): void
    {
        $applicant->load([
            'academicYear', 'period', 'documents.verifiedBy', 'payments.receiver', 'payments.verifier',
            'histories.changedBy', 'fitting', 'interview.answers', 'childInterview', 'observation', 'decision',
        ]);
        $applicant->setAttribute('sensitive', $sensitive);
        $applicant->setRelation('paymentSummary', app(PmbmPaymentService::class)->summary($applicant));
    }
}