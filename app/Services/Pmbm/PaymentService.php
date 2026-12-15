<?php

declare(strict_types=1);

namespace App\Services\Pmbm;

use App\Enums\Pmbm\PaymentStage;
use App\Enums\PmbmStatus;
use App\Models\PmbmApplicant;
use App\Models\PmbmPayment;
use App\Models\User;
use App\Services\Finance\PmbmFinanceSyncService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class PaymentService
{
    public function paymentSummary(PmbmApplicant $applicant): array
    {
        $applicant->loadMissing('period');
        $totalFee = (int) ($applicant->getAttribute('total_fee') ?? 0);
        if ($totalFee <= 0) {
            $totalFee = $this->configuredTotalFee($applicant);
        }

        $verifiedPaid = $this->verifiedPaidAmount($applicant);
        $storedPaid = $applicant->getAttribute('paid_amount');
        $paidAmount = $verifiedPaid > 0
            ? $verifiedPaid
            : (int) ($storedPaid ?? 0);

        $percent = (float) (
            $applicant->getAttribute('initial_payment_percent')
            ?: $applicant->period?->minimum_initial_payment_percent
            ?: 50
        );
        $storedInitialAmount = (int) ($applicant->getAttribute('initial_payment_amount') ?? 0);
        $initialAmount = $storedInitialAmount > 0
            ? $storedInitialAmount
            : (int) ceil($totalFee * $percent / 100);

        return [
            'total_fee' => $totalFee,
            'initial_payment_percent' => $percent,
            'initial_payment_amount' => $initialAmount,
            'paid_amount' => $paidAmount,
            'remaining_amount' => max(0, $totalFee - $paidAmount),
        ];
    }

    public function verifiedPaidAmount(PmbmApplicant $applicant, bool $fresh = false): int
    {
        if (! $fresh && $applicant->getAttribute('verified_paid_amount') !== null) {
            return (int) $applicant->getAttribute('verified_paid_amount');
        }

        if (! $fresh && $applicant->relationLoaded('payments') && $applicant->payments->isNotEmpty()) {
            return (int) $applicant->payments
                ->where('status', 'verified')
                ->sum('amount');
        }

        $query = PmbmPayment::query()->where('status', 'verified');
        if (Schema::hasColumn('pmbm_payments', 'applicant_id')) {
            $query->where(function ($q) use ($applicant): void {
                $q->where('pmbm_applicant_id', $applicant->id)
                    ->orWhere('applicant_id', $applicant->id);
            });
        } else {
            $query->where('pmbm_applicant_id', $applicant->id);
        }

        return (int) $query->sum('amount');
    }

    private function persistPaymentSummary(PmbmApplicant $applicant, array $summary, ?string $paymentStatus = null): void
    {
        $attributes = [];

        foreach ($summary as $column => $value) {
            if (Schema::hasColumn('pmbm_applicants', $column)) {
                $attributes[$column] = $value;
            }
        }

        if ($paymentStatus !== null && Schema::hasColumn('pmbm_applicants', 'payment_status')) {
            $attributes['payment_status'] = $paymentStatus;
        }

        if ($attributes !== []) {
            $applicant->forceFill($attributes)->save();
        }
    }

    public function configuredTotalFee(PmbmApplicant $applicant): int
    {
        $applicant->loadMissing('period');
        $period = $applicant->period;

        if ($period && Schema::hasTable('pmbm_fee_items')) {
            if ($period->relationLoaded('feeItems')) {
                $periodTotal = (int) $period->feeItems
                    ->where('is_active', true)
                    ->filter(fn ($item) => in_array($item->applies_to, ['all', $applicant->gender], true))
                    ->sum('amount');
            } else {
                $periodTotal = (int) $period->feeItems()
                    ->where('is_active', true)
                    ->whereIn('applies_to', ['all', $applicant->gender])
                    ->sum('amount');
            }

            if ($periodTotal > 0) {
                return $periodTotal;
            }
        }

        if (! $period
            || ! Schema::hasTable('pmbm_settings')
            || ! Schema::hasColumn('pmbm_settings', 'fee_items')
            || ! Schema::hasColumn('pmbm_settings', 'academic_year_id')) {
            return 0;
        }

        $setting = DB::table('pmbm_settings')
            ->where('academic_year_id', $period->academic_year_id)
            ->first();
        $items = $setting?->fee_items
            ? json_decode((string) $setting->fee_items, true)
            : null;

        if (! is_array($items)) {
            return 0;
        }

        return (int) collect($items)->sum(function ($item) use ($applicant): int {
            if (! is_array($item)) {
                return 0;
            }

            return (int) ($item[$applicant->gender === 'male' ? 'male' : 'female'] ?? $item['amount'] ?? 0);
        });
    }

    public function record(PmbmApplicant $applicant, int $amount, string $method, ?UploadedFile $proof, ?User $actor): PmbmPayment
    {
        if ($actor) {
            abort_unless($actor->can('pmbm.payment.record'), 403);
        }
        if ($amount < 1) {
            throw ValidationException::withMessages(['amount' => 'Nominal pembayaran harus lebih dari nol.']);
        }
        $path = null;
        try {
            if ($proof) {
                $path = $proof->store('pmbm/payments/'.$applicant->id, 'local');
                if (! $path) {
                    throw ValidationException::withMessages(['proof' => 'Bukti pembayaran gagal disimpan.']);
                }
            }

            return DB::transaction(function () use ($applicant, $amount, $method, $proof, $actor, $path): PmbmPayment {
                $locked = PmbmApplicant::query()->lockForUpdate()->findOrFail($applicant->id);
                if ($locked->status === PmbmStatus::Submitted) {
                    app(WorkflowService::class)->transition($locked, PmbmStatus::WaitingPayment, $actor, 'Melanjutkan pencatatan pembayaran pendaftar lama.');
                    $locked->refresh();
                }

                if (! in_array($locked->status, [PmbmStatus::WaitingPayment, PmbmStatus::PaymentVerification, PmbmStatus::Accepted], true)) {
                    throw ValidationException::withMessages(['payment' => 'Pembayaran tidak dapat dicatat pada tahap ini.']);
                }

                $summary = $this->paymentSummary($locked);
                $this->persistPaymentSummary($locked, $summary);

                if ($amount > $summary['remaining_amount']) {
                    throw ValidationException::withMessages(['amount' => 'Nominal melebihi sisa biaya.']);
                }

                $payment = $locked->payments()->create([
                    'payment_stage' => PaymentStage::Initial->value,
                    'amount' => $amount,
                    'payment_method' => $method,
                    'method' => $method,
                    'proof_path' => $path,
                    'proof_mime' => $proof?->getMimeType(),
                    'status' => 'pending',
                    'paid_at' => now(),
                    'created_by' => $actor?->id,
                ]);

                if ($locked->status === PmbmStatus::WaitingPayment) {
                    app(WorkflowService::class)->transition($locked, PmbmStatus::PaymentVerification, $actor);
                }
                $activity = activity('pmbm')->performedOn($locked)->withProperties(['payment_id' => $payment->id, 'amount' => $amount]);
                if ($actor) {
                    $activity->causedBy($actor);
                }
                $activity->log('Bukti pembayaran PMBM dicatat.');

                return $payment;
            });
        } catch (Throwable $exception) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $exception;
        }
    }

    public function verify(PmbmPayment $payment, User $actor, bool $approved, ?string $note): PmbmApplicant
    {
        abort_unless($actor->can('pmbm.payment.verify'), 403);

        return DB::transaction(function () use ($payment, $actor, $approved, $note): PmbmApplicant {
            $payment = PmbmPayment::query()->lockForUpdate()->findOrFail($payment->id);
            if ($payment->status !== 'pending') {
                throw ValidationException::withMessages(['payment' => 'Pembayaran sudah diperiksa.']);
            }
            $applicantId = $payment->pmbm_applicant_id ?: $payment->applicant_id;
            $applicant = PmbmApplicant::query()->lockForUpdate()->findOrFail($applicantId);
            $payment->update([
                'status' => $approved ? 'verified' : 'rejected',
                'verified_by' => $actor->id,
                'verified_at' => now(),
                'verification_note' => $note,
            ]);
            if ($approved) {
                $summary = $this->paymentSummary($applicant);
                $summary['paid_amount'] = $this->verifiedPaidAmount($applicant, fresh: true);
                if ($summary['paid_amount'] > $summary['total_fee']) {
                    throw ValidationException::withMessages(['payment' => 'Total pembayaran melebihi biaya PMBM.']);
                }
                $summary['remaining_amount'] = max(0, $summary['total_fee'] - $summary['paid_amount']);
                $paymentStatus = $summary['paid_amount'] >= $summary['total_fee']
                    ? 'paid'
                    : ($summary['paid_amount'] >= $summary['initial_payment_amount'] ? 'partial_requirement_met' : 'partial');
                $this->persistPaymentSummary($applicant, $summary, $paymentStatus);
                if ($applicant->status === PmbmStatus::PaymentVerification) {
                    app(WorkflowService::class)->transition($applicant, $summary['paid_amount'] >= $summary['initial_payment_amount'] ? PmbmStatus::PaymentConfirmed : PmbmStatus::WaitingPayment, $actor);
                }

                app(PmbmFinanceSyncService::class)->syncVerifiedPayment($payment->fresh(), $applicant->fresh(), $actor->id);
            } elseif ($applicant->status === PmbmStatus::PaymentVerification && ! $applicant->payments()->where('status', 'pending')->exists()) {
                app(WorkflowService::class)->transition($applicant, PmbmStatus::WaitingPayment, $actor);
            }
            activity('pmbm')->causedBy($actor)->performedOn($applicant)->withProperties(['payment_id' => $payment->id, 'approved' => $approved])->log('Pembayaran PMBM diverifikasi.');

            return $applicant->refresh();
        });
    }
}