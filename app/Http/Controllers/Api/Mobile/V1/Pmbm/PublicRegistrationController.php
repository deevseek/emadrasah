<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1\Pmbm;

use App\Enums\Pmbm\ApplicantStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pmbm\PmbmDraftRequest;
use App\Http\Requests\Pmbm\StoreApplicantRequest;
use App\Http\Resources\Mobile\PmbmDocumentResource;
use App\Http\Resources\Mobile\PmbmPaymentResource;
use App\Http\Resources\Mobile\PmbmPublicApplicantResource;
use App\Models\Pmbm\PmbmApplicant;
use App\Models\Pmbm\PmbmApplicantDocument;
use App\Models\Pmbm\PmbmDocumentRequirement;
use App\Models\PmbmPeriod;
use App\Models\Pmbm\PmbmSetting;
use App\Services\Pmbm\{PmbmDocumentService, PmbmPaymentService, PmbmPublicInformationService, PmbmRegistrationService, PmbmWorkflowService};
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class PublicRegistrationController extends Controller
{
    public function information(PmbmPublicInformationService $information): JsonResponse
    {
        $setting = $information->activeSetting();
        $period = $setting === null ? null : PmbmPeriod::query()->where('academic_year_id', $setting->academic_year_id)->latest()->first();
        $requirements = $this->requirementCollection($setting, $period);
        $fees = $setting === null ? $this->periodFees($period) : $information->fees($setting);
        $schedules = $setting?->schedule_items ?? [];

        return response()->json(['data' => $this->publicInformation($setting, $period, $requirements, $fees, $schedules), 'message' => 'Informasi penerimaan dimuat.'], 200);
    }

    public function requirements(PmbmPublicInformationService $information): JsonResponse
    {
        $setting = $information->activeSetting();
        $period = $setting === null ? null : PmbmPeriod::query()->where('academic_year_id', $setting->academic_year_id)->latest()->first();

        return response()->json(['data' => $this->requirementCollection($setting, $period)->values()->all(), 'message' => 'Persyaratan dimuat.'], 200);
    }

    public function fees(PmbmPublicInformationService $information): JsonResponse
    {
        $setting = $information->activeSetting();
        $period = $setting === null ? null : PmbmPeriod::query()->where('academic_year_id', $setting->academic_year_id)->latest()->first();
        $fees = $setting === null ? $this->periodFees($period) : $information->fees($setting);

        return response()->json(['data' => $fees->values()->all(), 'message' => 'Komponen biaya dimuat.'], 200);
    }

    public function schedules(PmbmPublicInformationService $information): JsonResponse
    {
        $setting = $information->activeSetting();
        $schedules = collect($setting?->schedule_items ?? [])->map(fn (array $item): array => [
            'title' => $item['title'] ?? 'Jadwal SPMB',
            'description' => $item['description'] ?? '',
            'scheduled_at' => $item['scheduled_at'] ?? null,
        ])->values();

        return response()->json(['data' => $schedules->all(), 'message' => 'Jadwal dimuat.'], 200);
    }

    public function createDraft(PmbmDraftRequest $request, PmbmRegistrationService $service): JsonResponse
    {
        $applicant = $service->createDraft($request->validated(), 'online');

        return response()->json([
            'data' => [
                'id' => $applicant->id,
                'token' => $applicant->public_token,
                'public_token' => $applicant->public_token,
                'status' => ['code' => ApplicantStatus::Draft->value, 'label' => ApplicantStatus::Draft->label()],
                'registration_number' => null,
                'updated_at' => $applicant->updated_at?->toIso8601String(),
            ],
            'message' => 'Draft pendaftaran dibuat.',
        ], 201);
    }

    public function updateDraft(Request $request, string $token, PmbmRegistrationService $service): JsonResponse
    {
        $applicant = $this->draft($token);
        if ($applicant->status !== ApplicantStatus::Draft) {
            throw ValidationException::withMessages(['status' => 'Draft sudah tidak dapat diubah.']);
        }

        $service->update($applicant, array_merge((array) $applicant->data, $request->validate([
            'academic_year_id' => ['sometimes', 'exists:academic_years,id'],
            'full_name' => ['sometimes', 'string', 'max:200'],
            'nickname' => ['sometimes', 'nullable', 'string', 'max:100'],
            'nik' => ['sometimes', 'nullable', 'string', 'max:30'],
            'nisn' => ['sometimes', 'nullable', 'string', 'max:30'],
            'citizenship' => ['sometimes', 'in:wni,wna'],
            'gender' => ['sometimes', 'in:male,female'],
            'birth_place' => ['sometimes', 'string', 'max:150'],
            'birth_date' => ['sometimes', 'date', 'before:today'],
            'religion' => ['sometimes', 'string', 'max:50'],
            'aspiration' => ['sometimes', 'string', 'max:100'],
            'child_order' => ['sometimes', 'integer', 'min:1', 'max:99'],
            'sibling_count' => ['sometimes', 'integer', 'min:0', 'max:99'],
            'parent_email' => ['sometimes', 'email', 'max:255'],
            'parent_phone' => ['sometimes', 'string', 'max:30'],
            'consent' => ['sometimes', 'accepted'],
        ])), null);

        return response()->json([
            'data' => [
                'id' => $applicant->id,
                'token' => $applicant->public_token,
                'status' => ['code' => ApplicantStatus::Draft->value, 'label' => ApplicantStatus::Draft->label()],
                'registration_number' => null,
            ],
            'message' => 'Draft diperbarui.',
        ]);
    }

    public function submitDraft(StoreApplicantRequest $request, string $token, PmbmRegistrationService $service): JsonResponse
    {
        $applicant = $this->draft($token);
        $submitted = $service->submitDraft($applicant, $request->validated(), null);
        $submitted->load(['academicYear', 'period', 'documents', 'payments.receiver', 'payments.verifier', 'decision']);
        $submitted->setRelation('paymentSummary', app(PmbmPaymentService::class)->summary($submitted));

        return response()->json([
            'data' => new PmbmPublicApplicantResource($submitted),
            'token' => $submitted->public_token,
            'message' => 'Pendaftaran berhasil dikirim.',
        ], 201);
    }

    public function register(StoreApplicantRequest $request, PmbmRegistrationService $service): JsonResponse
    {
        $applicant = $service->submit($request->validated(), 'online');
        $applicant->load(['academicYear', 'period', 'documents', 'payments.receiver', 'payments.verifier', 'decision']);
        $applicant->setRelation('paymentSummary', app(PmbmPaymentService::class)->summary($applicant));

        return response()->json([
            'data' => new PmbmPublicApplicantResource($applicant),
            'token' => $applicant->public_token,
            'message' => 'Pendaftaran berhasil dikirim.',
        ], 201);
    }

    public function status(Request $request, PmbmPaymentService $payments, PmbmWorkflowService $workflow, ?string $token = null): JsonResponse
    {
        $applicant = $token !== null
            ? PmbmApplicant::query()->where('public_token', $token)->firstOrFail()
            : PmbmApplicant::query()
                ->where('registration_number', $request->query('registration_number', $request->query('number')))
                ->whereDate('birth_date', $request->query('birth_date'))
                ->firstOrFail();

        $setting = PmbmSetting::query()->where('academic_year_id', $applicant->academic_year_id)->first();
        if ($applicant->decision?->finalized_at && $applicant->decision?->published_at === null && $setting?->announcement_at?->isPast()) {
            $workflow->publishDecision($applicant);
            $applicant->refresh()->load('decision');
        }

        $applicant->load(['academicYear', 'period', 'documents', 'payments.receiver', 'payments.verifier', 'decision']);
        $applicant->setRelation('paymentSummary', $payments->summary($applicant));

        return response()->json([
            'data' => new PmbmPublicApplicantResource($applicant),
            'message' => 'Status pendaftaran dimuat.',
        ]);
    }

    public function documents(string $token): JsonResponse
    {
        $applicant = $this->draft($token);
        $documents = $applicant->documents()->with('verifiedBy')->latest('version')->get();

        return response()->json([
            'data' => PmbmDocumentResource::collection($documents)->resolve(),
            'message' => 'Dokumen dimuat.',
        ]);
    }

    public function uploadDocument(Request $request, string $token, PmbmRegistrationService $service): JsonResponse
    {
        $applicant = $this->draft($token);
        $data = $request->validate([
            'document' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'document_type' => ['required', 'string', 'alpha_dash', 'max:100'],
        ]);

        $current = $applicant->currentDocuments()->where('document_type', $data['document_type'])->latest('version')->first();
        if ($current !== null && $current->status !== 'revision_required') {
            throw ValidationException::withMessages(['document' => 'Dokumen ini sudah lengkap; gunakan ganti dokumen hanya bila diminta perbaikan.']);
        }

        $document = $service->replaceDocument($applicant, $data['document_type'], $request->file('document'));
        $document->load('verifiedBy');

        return response()->json([
            'data' => new PmbmDocumentResource($document),
            'message' => 'Dokumen berhasil diunggah.',
        ], 201);
    }

    public function replaceDocument(Request $request, string $token, string $document, PmbmRegistrationService $service): JsonResponse
    {
        $applicant = $this->draft($token);
        $current = $applicant->documents()->findOrFail($document);
        if ($current->applicant_id !== $applicant->id || $current->status !== 'revision_required') {
            throw ValidationException::withMessages(['document' => 'Dokumen ini tidak sedang meminta perbaikan.']);
        }

        $data = $request->validate([
            'document' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);
        $updated = $service->replaceDocument($applicant, $current->document_type, $request->file('document'));
        $updated->load('verifiedBy');

        return response()->json([
            'data' => new PmbmDocumentResource($updated),
            'message' => 'Dokumen pengganti berhasil dikirim.',
        ], 201);
    }

    public function deleteDocument(string $token, string $document): JsonResponse
    {
        $applicant = $this->draft($token);
        $document = $applicant->documents()->findOrFail($document);
        if ($document->applicant_id !== $applicant->id) abort(404);
        if (in_array($document->status, ['valid', 'verified'], true)) {
            throw ValidationException::withMessages(['document' => 'Dokumen terverifikasi tidak dapat dihapus.']);
        }

        DB::transaction(function () use ($document): void {
            $path = $document->path;
            $document->delete();
            if ($path !== null && Storage::disk('local')->exists($path)) Storage::disk('local')->delete($path);
        });

        return response()->json(['message' => 'Dokumen dihapus.'], 200);
    }

    public function downloadDocument(string $token, string $document)
    {
        $applicant = $this->draft($token);
        $document = $applicant->documents()->findOrFail($document);
        if ($document->applicant_id !== $applicant->id) abort(404);
        abort_unless(Storage::disk('local')->exists($document->path), 404);

        return Storage::disk('local')->download($document->path, $document->original_name);
    }

    public function acceptance(string $token, PmbmDocumentService $documents): Response
    {
        $applicant = PmbmApplicant::query()->where('public_token', $token)->firstOrFail();
        abort_unless($applicant->decision?->published_at !== null && $applicant->decision?->decision === 'accepted', 404);

        return response($documents->acceptanceLetter($applicant), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="surat-penerimaan-'.$applicant->registration_number.'.pdf"',
        ]);
    }

    private function draft(string $token): PmbmApplicant
    {
        return PmbmApplicant::query()->where('public_token', $token)->firstOrFail();
    }

    private function requirementCollection(?PmbmSetting $setting, ?PmbmPeriod $period): Collection
    {
        if ($setting !== null) {
            return $setting->documentRequirements()
                ->where('is_active', true)
                ->whereIn('channel', ['online', 'both'])
                ->orderBy('sort_order')
                ->get();
        }

        return $period?->documentRequirements()->where('is_active', true)->whereIn('channel', ['online', 'both'])->orderBy('sort_order')->get() ?? collect();
    }

    private function periodFees(?PmbmPeriod $period): Collection
    {
        return $period?->feeItems()->where('is_active', true)->get()->map(fn ($item): array => [
            'name' => $item->label,
            'male' => $item->applies_to === 'female' ? 0 : (int) $item->amount,
            'female' => $item->applies_to === 'male' ? 0 : (int) $item->amount,
        ]) ?? collect();
    }

    private function publicInformation(?PmbmSetting $setting, ?PmbmPeriod $period, Collection $requirements, Collection $fees, array $schedules): array
    {
        $state = $setting === null ? 'closed' : ($setting->online_registration_enabled ? 'open' : 'closed');
        if ($setting?->registration_open_at && now()->lt($setting->registration_open_at)) $state = 'upcoming';
        if ($setting?->registration_close_at && now()->gt($setting->registration_close_at)) $state = 'closed';

        return [
            'academic_year' => $setting?->academicYear ? [
                'id' => $setting->academicYear->id,
                'name' => $setting->academicYear->name,
                'starts_at' => $setting->academicYear->starts_at?->toDateString(),
                'ends_at' => $setting->academicYear->ends_at?->toDateString(),
            ] : ($period?->academicYear ? [
                'id' => $period->academicYear->id,
                'name' => $period->academicYear->name,
                'starts_at' => $period->academicYear->starts_at?->toDateString(),
                'ends_at' => $period->academicYear->ends_at?->toDateString(),
            ] : null),
            'registration' => [
                'state' => $state,
                'open_at' => $setting?->registration_open_at?->toIso8601String(),
                'close_at' => $setting?->registration_close_at?->toIso8601String(),
                'online_enabled' => (bool) ($setting?->online_registration_enabled ?? false),
            ],
            'fees' => $fees->values()->all(),
            'schedule' => $schedules,
            'requirements' => $requirements->map(fn (PmbmDocumentRequirement $item): array => [
                'code' => $item->code,
                'label' => $item->label,
                'is_required' => (bool) $item->is_required,
                'channel' => $item->channel ?? 'both',
                'sort_order' => (int) $item->sort_order,
            ])->values()->all(),
            'admission_requirements' => $setting?->admission_requirements,
            'registration_instructions' => $setting?->registration_instructions,
            'payment' => $setting === null ? null : [
                'allowed_methods' => $setting->allowed_payment_methods ?? ['bank_transfer', 'virtual_account'],
                'minimum_initial_payment_percent' => (int) $setting->minimum_initial_payment_percent,
                'proof_required' => (bool) $setting->payment_proof_required,
                'instructions' => $setting->payment_instructions,
            ],
            'contact' => $setting === null ? null : [
                'phone' => $setting->panitia_phone,
                'email' => $setting->panitia_email,
            ],
        ];
    }
}