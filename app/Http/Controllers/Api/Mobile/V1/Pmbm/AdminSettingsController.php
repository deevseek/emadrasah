<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1\Pmbm;

use App\Http\Controllers\Controller;
use App\Models\Pmbm\PmbmDocumentRequirement;
use App\Models\Pmbm\PmbmInterviewQuestion;
use App\Models\PmbmPeriod;
use App\Models\Pmbm\PmbmSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class AdminSettingsController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()?->can('pmbm.settings.view'), 403, 'Anda tidak memiliki izin melihat pengaturan.');
        $period = PmbmPeriod::query()->with(['academicYear', 'feeItems', 'documentRequirements', 'interviewQuestions'])->latest()->firstOrFail();

        return response()->json(['data' => $this->payload($period), 'message' => 'Pengaturan dimuat.']);
    }

    public function show(Request $request, PmbmPeriod $period): JsonResponse
    {
        abort_unless($request->user()?->can('pmbm.settings.view'), 403, 'Anda tidak memiliki izin melihat pengaturan.');
        $period->load(['academicYear', 'feeItems', 'documentRequirements', 'interviewQuestions']);

        return response()->json(['data' => $this->payload($period), 'message' => 'Pengaturan dimuat.']);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()?->can('pmbm.settings.update'), 403, 'Anda tidak memiliki izin mengubah pengaturan.');
        $data = $request->validate([
            'academic_year_id' => ['required', 'exists:academic_years,id', 'unique:pmbm_periods,academic_year_id'],
            'number_prefix' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9-]+$/'],
        ]);

        $period = DB::transaction(function () use ($data): PmbmPeriod {
            $period = PmbmPeriod::create([...$data, 'is_open' => false]);
            PmbmSetting::firstOrCreate(
                ['academic_year_id' => $data['academic_year_id']],
                ['title' => 'Penerimaan Murid Baru Madrasah', 'enabled' => true, 'registration_prefix' => $data['number_prefix'], 'online_registration_enabled' => true, 'offline_registration_enabled' => true, 'minimum_initial_payment_percent' => 50, 'allowed_payment_methods' => ['bank_transfer', 'virtual_account'], 'payment_proof_required' => true],
            );

            return $period;
        });

        return response()->json(['data' => $this->payload($period->load(['academicYear', 'feeItems', 'documentRequirements', 'interviewQuestions'])), 'message' => 'Periode penerimaan dibuat.'], 201);
    }

    public function update(Request $request, PmbmPeriod $period): JsonResponse
    {
        abort_unless($request->user()?->can('pmbm.settings.update'), 403, 'Anda tidak memiliki izin mengubah pengaturan.');
        $data = $request->validate([
            'number_prefix' => ['sometimes', 'string', 'max:30', 'regex:/^[A-Z0-9-]+$/'],
            'quota' => ['nullable', 'integer', 'min:1'],
            'opens_at' => ['nullable', 'date'],
            'closes_at' => ['nullable', 'date', 'after_or_equal:opens_at'],
            'minimum_initial_payment_percent' => ['sometimes', 'numeric', 'between:1,100'],
            'requirements' => ['nullable', 'string', 'max:5000'],
            'contact' => ['nullable', 'string', 'max:2000'],
            'payment_instructions' => ['nullable', 'string', 'max:3000'],
            'is_open' => ['sometimes', 'boolean'],
            'title' => ['sometimes', 'string', 'max:255'],
            'enabled' => ['sometimes', 'boolean'],
            'registration_open_at' => ['nullable', 'date'],
            'registration_close_at' => ['nullable', 'date', 'after:registration_open_at'],
            'quota_total' => ['nullable', 'integer', 'min:1'],
            'allowed_payment_methods' => ['sometimes', 'array', 'min:1'],
            'allowed_payment_methods.*' => ['in:bank_transfer,virtual_account'],
            'payment_proof_required' => ['sometimes', 'boolean'],
            'require_fitting' => ['sometimes', 'boolean'],
            'require_parent_interview' => ['sometimes', 'boolean'],
            'require_child_interview' => ['sometimes', 'boolean'],
            'require_child_observation' => ['sometimes', 'boolean'],
            'require_headmaster_approval' => ['sometimes', 'boolean'],
            'require_payment_before_registration_complete' => ['sometimes', 'boolean'],
            'announcement_at' => ['nullable', 'date'],
            'admission_requirements' => ['nullable', 'string', 'max:10000'],
            'registration_instructions' => ['nullable', 'string', 'max:5000'],
            'fee_items' => ['nullable', 'array'],
        ]);

        DB::transaction(function () use ($period, $data): void {
            $period->update(collect($data)->only([
                'number_prefix', 'quota', 'opens_at', 'closes_at', 'minimum_initial_payment_percent',
                'requirements', 'contact', 'payment_instructions', 'is_open',
            ])->all());

            $setting = $this->setting($period);
            if (array_key_exists('quota', $data) && ! array_key_exists('quota_total', $data)) {
                $data['quota_total'] = $data['quota'];
            }
            $setting->update(collect($data)->only([
                'title', 'enabled', 'registration_open_at', 'registration_close_at', 'quota_total',
                'minimum_initial_payment_percent', 'payment_instructions', 'payment_proof_required',
                'require_fitting', 'require_parent_interview', 'require_child_interview',
                'require_child_observation', 'require_headmaster_approval',
                'require_payment_before_registration_complete', 'announcement_at',
                'admission_requirements', 'registration_instructions',
            ])->all());

            if ($data['allowed_payment_methods'] ?? null) {
                $setting->update(['allowed_payment_methods' => $data['allowed_payment_methods']]);
            }

            if ($data['fee_items'] ?? null) {
                $this->syncFees($period, $data['fee_items']);
                $setting->update(['fee_items' => $this->feePayload($period)]);
            }
        });

        $period->load(['academicYear', 'feeItems', 'documentRequirements', 'interviewQuestions']);

        return response()->json(['data' => $this->payload($period), 'message' => 'Pengaturan diperbarui.']);
    }

    public function updateFees(Request $request, PmbmPeriod $period): JsonResponse
    {
        abort_unless($request->user()?->can('pmbm.settings.update'), 403, 'Anda tidak memiliki izin mengubah pengaturan.');
        $data = $request->validate([
            'fee_items' => ['required', 'array', 'min:1'],
            'fee_items.*.name' => ['required', 'string', 'max:100'],
            'fee_items.*.male' => ['nullable', 'numeric', 'min:0'],
            'fee_items.*.female' => ['nullable', 'numeric', 'min:0'],
            'fee_items.*.amount' => ['nullable', 'numeric', 'min:0'],
        ]);

        DB::transaction(function () use ($period, $data): void {
            $this->syncFees($period, $data['fee_items']);
            $this->setting($period)->update(['fee_items' => $this->feePayload($period)]);
        });
        $period->load(['academicYear', 'feeItems', 'documentRequirements', 'interviewQuestions']);

        return response()->json(['data' => $this->payload($period), 'message' => 'Komponen biaya diperbarui.']);
    }

    public function updateDocuments(Request $request, PmbmPeriod $period): JsonResponse
    {
        abort_unless($request->user()?->can('pmbm.settings.update'), 403, 'Anda tidak memiliki izin mengubah pengaturan.');
        $data = $request->validate(['items' => ['required', 'array']]);
        foreach ($data['items'] as $id => $item) {
            $requirement = PmbmDocumentRequirement::query()->where('pmbm_period_id', $period->id)->findOrFail($id);
            $requirement->update([
                'is_required' => (bool) ($item['is_required'] ?? false),
                'is_active' => (bool) ($item['is_active'] ?? false),
            ]);
            if (Schema::hasColumn('pmbm_document_requirements', 'setting_id') && $requirement->setting_id !== null) {
                $payload = ['label' => $requirement->label, 'is_required' => $requirement->is_required, 'is_active' => $requirement->is_active];
                if (Schema::hasColumn('pmbm_document_requirements', 'channel')) $payload['channel'] = $requirement->channel ?? 'both';
                PmbmDocumentRequirement::query()->updateOrCreate(
                    ['setting_id' => $requirement->setting_id, 'code' => $requirement->code],
                    $payload,
                );
            }
        }

        return response()->json(['data' => $this->payload($period->load(['academicYear', 'feeItems', 'documentRequirements', 'interviewQuestions'])), 'message' => 'Persyaratan diperbarui.']);
    }

    public function addRequirement(Request $request, PmbmPeriod $period): JsonResponse
    {
        abort_unless($request->user()?->can('pmbm.settings.update'), 403, 'Anda tidak memiliki izin mengubah pengaturan.');
        $data = $request->validate([
            'code' => ['required', 'alpha_dash', 'max:60'],
            'label' => ['nullable', 'string', 'max:150'],
            'name' => ['nullable', 'string', 'max:150'],
            'is_required' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'channel' => ['nullable', 'in:online,offline,both'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $label = $data['label'] ?? $data['name'];
        abort_if($label === null, 422, 'Label dokumen wajib diisi.');
        $attributes = [
            'pmbm_period_id' => $period->id,
            'code' => $data['code'],
            'label' => $label,
            'is_required' => (bool) ($data['is_required'] ?? false),
            'is_active' => (bool) ($data['is_active'] ?? true),
            'channel' => $data['channel'] ?? 'both',
            'sort_order' => (int) ($data['sort_order'] ?? ((int) $period->documentRequirements()->max('sort_order') + 1)),
        ];
        if (Schema::hasColumn('pmbm_document_requirements', 'name')) $attributes['name'] = $data['label'];
        if (Schema::hasColumn('pmbm_document_requirements', 'channel')) $attributes['channel'] = $data['channel'] ?? 'both';

        $setting = $this->setting($period);
        $settingPayload = ['label' => $label, 'is_required' => $attributes['is_required'], 'is_active' => $attributes['is_active'], 'sort_order' => $attributes['sort_order'], 'pmbm_period_id' => $period->id];
        if (Schema::hasColumn('pmbm_document_requirements', 'channel')) $settingPayload['channel'] = $data['channel'] ?? 'both';
        $requirement = $setting->documentRequirements()->updateOrCreate(
            ['code' => $data['code']],
            $settingPayload,
        );

        return response()->json(['data' => $this->payload($period->load(['academicYear', 'feeItems', 'documentRequirements', 'interviewQuestions'])), 'message' => 'Persyaratan dokumen ditambahkan.'], 201);
    }

    public function addQuestion(Request $request, PmbmPeriod $period): JsonResponse
    {
        abort_unless($request->user()?->can('pmbm.settings.update'), 403, 'Anda tidak memiliki izin mengubah pengaturan.');
        $data = $request->validate([
            'audience' => ['required', 'in:parent,child'],
            'question' => ['required', 'string', 'max:1000'],
            'options' => ['nullable', 'array'],
            'required' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $question = PmbmInterviewQuestion::create([
            'pmbm_period_id' => $period->id,
            'audience' => $data['audience'],
            'question' => $data['question'],
            'options' => $data['options'] ?? [],
            'required' => (bool) ($data['required'] ?? false),
            'is_active' => (bool) ($data['is_active'] ?? true),
            'sort_order' => (int) ($data['sort_order'] ?? ((int) $period->interviewQuestions()->max('sort_order') + 1)),
        ]);

        return response()->json(['data' => ['id' => $question->id, 'audience' => $question->audience, 'question' => $question->question, 'required' => (bool) $question->required, 'is_active' => (bool) $question->is_active]], 201);
    }

    public function updateSchedule(Request $request, PmbmPeriod $period): JsonResponse
    {
        abort_unless($request->user()?->can('pmbm.settings.update'), 403, 'Anda tidak memiliki izin mengubah pengaturan.');
        $data = $request->validate(['schedule_items' => ['required', 'array']]);
        $this->setting($period)->update(['schedule_items' => $data['schedule_items']]);

        return response()->json(['data' => $this->payload($period->load(['academicYear', 'feeItems', 'documentRequirements', 'interviewQuestions'])), 'message' => 'Jadwal diperbarui.']);
    }

    private function payload(PmbmPeriod $period): array
    {
        $period->load(['academicYear', 'feeItems', 'documentRequirements', 'interviewQuestions']);
        $setting = $this->setting($period);

        return [
            'period' => [
                'id' => $period->id,
                'academic_year_id' => $period->academic_year_id,
                'number_prefix' => $period->number_prefix,
                'quota' => $period->quota,
                'opens_at' => $period->opens_at?->toDateString(),
                'closes_at' => $period->closes_at?->toDateString(),
                'is_open' => (bool) $period->is_open,
                'minimum_initial_payment_percent' => (int) $period->minimum_initial_payment_percent,
                'require_head_approval' => (bool) $period->require_head_approval,
                'requirements' => $period->requirements,
                'contact' => $period->contact,
                'payment_instructions' => $period->payment_instructions,
                'academic_year' => $period->academicYear ? ['id' => $period->academicYear->id, 'name' => $period->academicYear->name] : null,
            ],
            'setting' => $setting === null ? null : [
                'id' => $setting->id,
                'title' => $setting->title,
                'enabled' => (bool) $setting->enabled,
                'registration_prefix' => $setting->registration_prefix,
                'registration_open_at' => $setting->registration_open_at?->toIso8601String(),
                'registration_close_at' => $setting->registration_close_at?->toIso8601String(),
                'quota_total' => $setting->quota_total,
                'minimum_initial_payment_percent' => (int) $setting->minimum_initial_payment_percent,
                'allowed_payment_methods' => $setting->allowed_payment_methods,
                'payment_proof_required' => (bool) $setting->payment_proof_required,
                'require_fitting' => (bool) $setting->require_fitting,
                'require_parent_interview' => (bool) $setting->require_parent_interview,
                'require_child_interview' => (bool) $setting->require_child_interview,
                'require_child_observation' => (bool) $setting->require_child_observation,
                'require_headmaster_approval' => (bool) $setting->require_headmaster_approval,
                'require_payment_before_registration_complete' => (bool) $setting->require_payment_before_registration_complete,
                'announcement_at' => $setting->announcement_at?->toIso8601String(),
                'admission_requirements' => $setting->admission_requirements,
                'registration_instructions' => $setting->registration_instructions,
                'payment_instructions' => $setting->payment_instructions,
            ],
            'fees' => $period->feeItems->where('is_active', true)->map(fn ($item): array => [
                'id' => $item->id,
                'name' => $item->label,
                'amount' => (int) $item->amount,
                'applies_to' => $item->applies_to,
            ])->values()->all(),
            'documents' => $period->documentRequirements->map(fn ($item): array => [
                'id' => $item->id,
                'code' => $item->code,
                'label' => $item->label,
                'is_required' => (bool) $item->is_required,
                'is_active' => (bool) $item->is_active,
                'channel' => $item->channel ?? 'both',
                'sort_order' => (int) $item->sort_order,
            ])->values()->all(),
            'questions' => $period->interviewQuestions->map(fn ($item): array => [
                'id' => $item->id,
                'audience' => $item->audience,
                'question' => $item->question,
                'options' => $item->options,
                'required' => (bool) $item->required,
                'is_active' => (bool) $item->is_active,
                'sort_order' => (int) $item->sort_order,
            ])->values()->all(),
            'schedule' => $setting?->schedule_items ?? [],
        ];
    }

    private function setting(PmbmPeriod $period): PmbmSetting
    {
        return PmbmSetting::query()->where('academic_year_id', $period->academic_year_id)->firstOrFail();
    }

    private function syncFees(PmbmPeriod $period, array $items): void
    {
        $period->feeItems()->update(['is_active' => false]);
        foreach (array_values($items) as $index => $item) {
            $name = (string) ($item['name'] ?? $item['label'] ?? '');
            $male = (float) ($item['male'] ?? $item['amount'] ?? 0);
            $female = (float) ($item['female'] ?? $item['amount'] ?? 0);
            if ($name === '') continue;
            $rows = $male === $female
                ? [['amount' => $male, 'applies_to' => 'all']]
                : [['amount' => $male, 'applies_to' => 'male'], ['amount' => $female, 'applies_to' => 'female']];
            foreach ($rows as $row) {
                $period->feeItems()->updateOrCreate(
                    ['label' => $name, 'applies_to' => $row['applies_to']],
                    ['amount' => $row['amount'], 'is_active' => true, 'sort_order' => $index],
                );
            }
        }
    }

    private function feePayload(PmbmPeriod $period): array
    {
        $grouped = [];
        foreach ($period->feeItems()->where('is_active', true)->get() as $item) {
            $label = preg_replace('/\s+\((Putra|Putri)\)$/u', '', $item->label) ?: $item->label;
            $grouped[$label] ??= ['name' => $label, 'male' => 0, 'female' => 0];
            if ($item->applies_to === 'all') {
                $grouped[$label]['male'] = (int) $item->amount;
                $grouped[$label]['female'] = (int) $item->amount;
            } elseif ($item->applies_to === 'male') {
                $grouped[$label]['male'] = (int) $item->amount;
            } elseif ($item->applies_to === 'female') {
                $grouped[$label]['female'] = (int) $item->amount;
            }
        }

        return array_values($grouped);
    }
}