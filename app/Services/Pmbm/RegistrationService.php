<?php

declare(strict_types=1);

namespace App\Services\Pmbm;

use App\Enums\PmbmStatus;
use App\Models\PmbmApplicant;
use App\Models\PmbmDocument;
use App\Models\PmbmPeriod;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
use App\Mail\PmbmRegistrationMail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class RegistrationService
{
    public function submit(PmbmPeriod $period, array $data, string $source, ?int $actorId = null, ?int $draftId = null): array
    {
        abort_unless(in_array($source, ['online', 'offline'], true), 422);
        if ($source === 'offline') {
            abort_unless($actorId && User::query()->findOrFail($actorId)->can('pmbm.applicant.create'), 403);
        }
        $stored = [];
        try {
            $result = DB::transaction(function () use ($period, $data, $source, $actorId, $draftId, &$stored): array {
                $period = PmbmPeriod::query()->lockForUpdate()->findOrFail($period->id);
                if (! $period->is_open || ($period->opens_at && now()->lt($period->opens_at->startOfDay())) || ($period->closes_at && now()->gt($period->closes_at->endOfDay()))) {
                    throw ValidationException::withMessages(['period' => 'Pendaftaran PMBM belum dibuka atau sudah ditutup.']);
                }
                if (! empty($data['nik']) && PmbmApplicant::query()->where('pmbm_period_id', $period->id)->where('nik', $data['nik'])->exists()) {
                    throw ValidationException::withMessages(['nik' => 'NIK sudah terdaftar pada periode ini.']);
                }
                if (! empty($data['nisn']) && PmbmApplicant::query()->where('pmbm_period_id', $period->id)->where('nisn', $data['nisn'])->exists()) {
                    throw ValidationException::withMessages(['nisn' => 'NISN sudah terdaftar pada periode ini.']);
                }
                if (empty($data['nik']) && empty($data['nisn']) && PmbmApplicant::query()
                    ->where('pmbm_period_id', $period->id)
                    ->where('full_name', $data['full_name'])
                    ->whereDate('birth_date', $data['birth_date'])
                    ->where('guardian_phone', $data['guardian_phone'])
                    ->whereNotNull('submitted_at')->exists()) {
                    throw ValidationException::withMessages(['full_name' => 'Pendaftaran dengan nama, tanggal lahir, dan nomor wali yang sama sudah tercatat.']);
                }
                $requiredIds = $period->documentRequirements()->where('is_active', true)->where('is_required', true)->pluck('id')->all();
                foreach ($requiredIds as $requiredId) {
                    if (! isset($data['documents'][$requiredId])) {
                        throw ValidationException::withMessages(['documents' => 'Seluruh dokumen wajib harus diunggah.']);
                    }
                }
                $totalFee = (int) $period->feeItems()->where('is_active', true)->whereIn('applies_to', ['all', $data['gender']])->sum('amount');
                $percent = round((float) $period->minimum_initial_payment_percent, 2);
                $initialAmount = (int) ceil($totalFee * $percent / 100);
                $period->increment('last_number');
                $token = Str::random(48);
                $number = implode('-', [$period->number_prefix, substr($period->academicYear->name, 0, 4), str_pad((string) $period->last_number, 4, '0', STR_PAD_LEFT)]);
                $draft = $draftId ? PmbmApplicant::query()->lockForUpdate()->whereKey($draftId)->where('pmbm_period_id', $period->id)->where('registration_source', $source)->where('created_by', $actorId)->where('status', PmbmStatus::Draft->value)->first() : null;
                $attributes = [
                    'pmbm_period_id' => $period->id,
                    'registration_number' => $number,
                    'registration_source' => $source,
                    'status' => PmbmStatus::FormSubmitted,
                    'full_name' => $data['full_name'],
                    'nickname' => $data['nickname'] ?? null,
                    'nik' => $data['nik'] ?? null,
                    'nisn' => $data['nisn'] ?? null,
                    'gender' => $data['gender'],
                    'birth_place' => $data['birth_place'] ?? null,
                    'birth_date' => $data['birth_date'],
                    'religion' => $data['religion'] ?? null,
                    'previous_school' => $data['previous_school'] ?? null,
                    'family_card_number' => $data['family_card_number'] ?? null,
                    'head_of_family' => $data['head_of_family'] ?? null,
                    'identity_data' => ['child_order' => $data['child_order'] ?? null, 'sibling_count' => $data['sibling_count'] ?? null, 'nationality' => $data['nationality'] ?? 'WNI', 'previous_school_address' => $data['previous_school_address'] ?? null],
                    'guardian_name' => $data['guardian_name'],
                    'guardian_phone' => $data['guardian_phone'],
                    'guardian_email' => $data['guardian_email'] ?? null,
                    'address_data' => ['address' => $data['address'], ...($data['address_detail'] ?? [])],
                    'father_data' => ['name' => $data['father_name'] ?? null, ...($data['father'] ?? [])],
                    'mother_data' => ['name' => $data['mother_name'] ?? null, ...($data['mother'] ?? [])],
                    'guardian_data' => $data['guardian'] ?? null,
                    'additional_data' => ['special_needs' => $data['special_needs'] ?? null, 'health_note' => $data['health_note'] ?? null, 'allergies' => $data['allergies'] ?? null],
                    'status_token_hash' => hash('sha256', $token),
                    'total_fee' => $totalFee,
                    'initial_payment_percent' => $percent,
                    'initial_payment_amount' => $initialAmount,
                    'remaining_amount' => $totalFee,
                    'consent_at' => now(),
                    'submitted_at' => now(),
                    'created_by' => $actorId,
                    'draft_data' => null,
                ];
                $applicant = $draft ?: new PmbmApplicant;
                $applicant->fill($attributes)->save();
                foreach ($data['documents'] ?? [] as $requirementId => $file) {
                    $requirement = $period->documentRequirements()->whereKey($requirementId)->where('is_active', true)->firstOrFail();
                    $path = $file->store('pmbm/'.$period->id.'/'.$applicant->id, 'local');
                    if (! $path) throw ValidationException::withMessages(['documents' => 'Berkas gagal disimpan.']);
                    $stored[] = $path;
                    PmbmDocument::query()->create(['pmbm_applicant_id' => $applicant->id, 'pmbm_document_requirement_id' => $requirement->id, 'path' => $path, 'mime_type' => $file->getMimeType(), 'status' => 'uploaded']);
                }
                $applicant->histories()->create(['from_status' => $draft ? PmbmStatus::Draft->value : null, 'to_status' => PmbmStatus::FormSubmitted->value, 'changed_by' => $actorId, 'note' => 'Formulir dikirim.']);
                app(WorkflowService::class)->transition($applicant, PmbmStatus::WaitingPayment);
                activity('pmbm')->performedOn($applicant)->log('Pendaftaran PMBM dibuat.');
                return [$applicant, $token];
            });
            [$applicant, $token] = $result;
            if ($applicant->guardian_email) {
                try {
                    Mail::to($applicant->guardian_email)->send(new PmbmRegistrationMail($applicant, $token));
                    activity('pmbm')->performedOn($applicant)->log('Email tanda terima PMBM dikirim.');
                } catch (Throwable $exception) {
                    Log::error('Gagal menjadwalkan email PMBM.', ['applicant_id' => $applicant->id, 'exception' => $exception]);
                }
            }
            return $result;
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($stored);
            throw $exception;
        }
    }
}
