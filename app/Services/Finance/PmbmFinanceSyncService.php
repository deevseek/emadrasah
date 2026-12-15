<?php

declare(strict_types=1);

namespace App\Services\Finance;

use App\Enums\Pmbm\PaymentStage;
use App\Enums\Pmbm\PaymentStatus;
use App\Models\Finance\StudentPayment;
use App\Models\Pmbm\PmbmApplicant as ModernPmbmApplicant;
use App\Models\Pmbm\PmbmPayment as ModernPmbmPayment;
use App\Models\PmbmApplicant;
use App\Models\PmbmPayment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PmbmFinanceSyncService
{
    public function syncVerifiedPayment(
        PmbmPayment|ModernPmbmPayment $payment,
        PmbmApplicant|ModernPmbmApplicant|null $applicant = null,
        ?int $actorId = null
    ): ?StudentPayment {
        if (! Schema::hasTable('student_payments') || ! Schema::hasColumn('student_payments', 'pmbm_payment_id')) {
            return null;
        }

        $status = $payment->status instanceof PaymentStatus
            ? $payment->status->value
            : (string) $payment->status;

        if ($status !== 'verified') {
            return null;
        }

        return DB::transaction(function () use ($payment, $applicant, $actorId): StudentPayment {
            $applicantId = $applicant?->id
                ?? $payment->getAttribute('pmbm_applicant_id')
                ?? $payment->getAttribute('applicant_id');

            if (! $applicant && $applicantId) {
                $applicant = PmbmApplicant::query()->with('period.academicYear')->find($applicantId);
            } elseif ($applicant instanceof PmbmApplicant) {
                $applicant->loadMissing('period.academicYear');
            }

            $existing = StudentPayment::query()
                ->where('pmbm_payment_id', $payment->id)
                ->lockForUpdate()
                ->first();

            $method = $this->normalizeMethod(
                (string) ($payment->getAttribute('payment_method') ?: $payment->getAttribute('method') ?: 'other')
            );
            $paidAt = $payment->paid_at ?: $payment->verified_at ?: now();
            $stage = $payment->getAttribute('payment_stage');
            $stageValue = $stage instanceof PaymentStage ? $stage->value : ($stage ?: 'initial');

            $academicYearId = $applicant?->getAttribute('academic_year_id')
                ?? ($applicant instanceof PmbmApplicant ? $applicant->period?->academic_year_id : null);

            $metadata = [
                'type' => 'pmbm',
                'pmbm_payment_id' => $payment->id,
                'pmbm_applicant_id' => $applicant?->id ?? $applicantId,
                'registration_number' => $applicant?->registration_number,
                'applicant_name' => $applicant?->full_name,
                'payment_stage' => $stageValue,
                'academic_year_id' => $academicYearId,
                'verification_note' => $payment->verification_note,
                'note' => 'Pemasukan pendaftaran siswa baru (PMBM)',
            ];

            $studentId = $applicant?->student_id ?: $existing?->student_id;
            $bankReference = $this->resolveBankReference(
                $payment->getAttribute('reference_number'),
                $existing?->id
            );

            if ($existing) {
                $existing->update([
                    'student_id' => $studentId,
                    'pmbm_applicant_id' => $applicant?->id ?? $existing->pmbm_applicant_id ?? $applicantId,
                    'payment_method' => $method,
                    'bank_reference' => $existing->bank_reference ?: $bankReference,
                    'amount' => $payment->amount,
                    'paid_at' => $paidAt,
                    'status' => 'succeeded',
                    'source' => 'pmbm',
                    'metadata' => array_merge($existing->metadata ?? [], array_filter($metadata, fn ($v) => $v !== null)),
                ]);

                return $existing->refresh();
            }

            $paymentNumber = 'PMBM-PAY-'.$paidAt->format('Ymd').'-'.str_pad((string) $payment->id, 6, '0', STR_PAD_LEFT);
            if (StudentPayment::query()->where('payment_number', $paymentNumber)->exists()) {
                $paymentNumber .= '-'.$payment->id;
            }

            return StudentPayment::query()->create([
                'student_id' => $studentId,
                'invoice_id' => null,
                'pmbm_payment_id' => $payment->id,
                'pmbm_applicant_id' => $applicant?->id ?? $applicantId,
                'payment_number' => $paymentNumber,
                'payment_method' => $method,
                'bank_provider' => null,
                'bank_reference' => $bankReference,
                'amount' => $payment->amount,
                'paid_at' => $paidAt,
                'status' => 'succeeded',
                'source' => 'pmbm',
                'metadata' => array_filter($metadata, fn ($v) => $v !== null),
                'created_by' => $actorId
                    ?? $payment->getAttribute('verified_by')
                    ?? $payment->getAttribute('received_by')
                    ?? $payment->getAttribute('created_by'),
            ]);
        });
    }

    public function linkApplicantPaymentsToStudent(int $applicantId, int $studentId): int
    {
        if (! Schema::hasTable('student_payments') || ! Schema::hasColumn('student_payments', 'pmbm_applicant_id')) {
            return 0;
        }

        return StudentPayment::query()
            ->where('pmbm_applicant_id', $applicantId)
            ->whereNull('student_id')
            ->update(['student_id' => $studentId]);
    }

    /**
     * @return array{synced:int,updated:int,skipped:int}
     */
    public function syncAllVerified(bool $dryRun = false): array
    {
        $stats = ['synced' => 0, 'updated' => 0, 'skipped' => 0];

        if (! Schema::hasTable('pmbm_payments') || ! Schema::hasTable('student_payments')) {
            return $stats;
        }

        PmbmPayment::query()
            ->where('status', 'verified')
            ->orderBy('id')
            ->chunkById(200, function ($payments) use (&$stats, $dryRun): void {
                foreach ($payments as $payment) {
                    $alreadyExists = StudentPayment::query()
                        ->where('pmbm_payment_id', $payment->id)
                        ->exists();

                    if ($dryRun) {
                        $stats[$alreadyExists ? 'updated' : 'synced']++;
                        continue;
                    }

                    $synced = $this->syncVerifiedPayment($payment);
                    if (! $synced) {
                        $stats['skipped']++;
                        continue;
                    }

                    $stats[$alreadyExists ? 'updated' : 'synced']++;
                }
            });

        return $stats;
    }

    public function normalizeMethod(string $method): string
    {
        return match (strtolower(trim($method))) {
            'cash', 'tunai' => 'cash',
            'transfer', 'bank_transfer' => 'bank_transfer',
            'bri_briva', 'briva' => 'bri_briva',
            'bri_qris', 'qris' => 'bri_qris',
            default => 'other',
        };
    }

    private function resolveBankReference(mixed $reference, ?int $ignorePaymentId = null): ?string
    {
        $value = is_string($reference) ? trim($reference) : '';
        if ($value === '') {
            return null;
        }

        $exists = StudentPayment::query()
            ->where('bank_reference', $value)
            ->when($ignorePaymentId, fn ($q) => $q->where('id', '!=', $ignorePaymentId))
            ->exists();

        return $exists ? null : $value;
    }
}