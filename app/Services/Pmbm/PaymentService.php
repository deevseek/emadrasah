<?php

declare(strict_types=1);

namespace App\Services\Pmbm;

use App\Enums\PmbmStatus;
use App\Models\PmbmApplicant;
use App\Models\PmbmPayment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class PaymentService
{
    public function record(PmbmApplicant $applicant, int $amount, string $method, ?UploadedFile $proof, ?User $actor): PmbmPayment
    {
        if ($actor) abort_unless($actor->can('pmbm.payment.record'), 403);
        if ($amount < 1) throw ValidationException::withMessages(['amount' => 'Nominal pembayaran harus lebih dari nol.']);
        $path = null;
        try {
            if ($proof) {
                $path = $proof->store('pmbm/payments/'.$applicant->id, 'local');
                if (! $path) throw ValidationException::withMessages(['proof' => 'Bukti pembayaran gagal disimpan.']);
            }
            return DB::transaction(function () use ($applicant, $amount, $method, $proof, $actor, $path): PmbmPayment {
                $locked = PmbmApplicant::query()->lockForUpdate()->findOrFail($applicant->id);
                if (! in_array($locked->status, [PmbmStatus::WaitingPayment, PmbmStatus::PaymentVerification, PmbmStatus::Accepted], true)) {
                    throw ValidationException::withMessages(['payment' => 'Pembayaran tidak dapat dicatat pada tahap ini.']);
                }
                if ($amount > $locked->remaining_amount) throw ValidationException::withMessages(['amount' => 'Nominal melebihi sisa biaya.']);
                $payment = $locked->payments()->create(['amount' => $amount, 'method' => $method, 'proof_path' => $path, 'proof_mime' => $proof?->getMimeType(), 'status' => 'pending', 'paid_at' => now(), 'created_by' => $actor?->id]);
                if ($locked->status === PmbmStatus::WaitingPayment) app(WorkflowService::class)->transition($locked, PmbmStatus::PaymentVerification, $actor);
                $activity = activity('pmbm')->performedOn($locked)->withProperties(['payment_id' => $payment->id, 'amount' => $amount]);
                if ($actor) $activity->causedBy($actor);
                $activity->log('Bukti pembayaran PMBM dicatat.');
                return $payment;
            });
        } catch (Throwable $exception) {
            if ($path) Storage::disk('local')->delete($path);
            throw $exception;
        }
    }

    public function verify(PmbmPayment $payment, User $actor, bool $approved, ?string $note): PmbmApplicant
    {
        abort_unless($actor->can('pmbm.payment.verify'), 403);
        return DB::transaction(function () use ($payment, $actor, $approved, $note): PmbmApplicant {
            $payment = PmbmPayment::query()->lockForUpdate()->findOrFail($payment->id);
            if ($payment->status !== 'pending') throw ValidationException::withMessages(['payment' => 'Pembayaran sudah diperiksa.']);
            $applicant = PmbmApplicant::query()->lockForUpdate()->findOrFail($payment->pmbm_applicant_id);
            $payment->update(['status' => $approved ? 'verified' : 'rejected', 'verified_by' => $actor->id, 'verified_at' => now(), 'note' => $note]);
            if ($approved) {
                $paid = (int) $applicant->payments()->where('status', 'verified')->sum('amount');
                if ($paid > $applicant->total_fee) throw ValidationException::withMessages(['payment' => 'Total pembayaran melebihi biaya PMBM.']);
                $applicant->update(['paid_amount' => $paid, 'remaining_amount' => max(0, (int) $applicant->total_fee - $paid), 'payment_status' => $paid >= $applicant->total_fee ? 'paid' : ($paid >= $applicant->initial_payment_amount ? 'partial_requirement_met' : 'partial')]);
                if ($applicant->status === PmbmStatus::PaymentVerification) {
                    app(WorkflowService::class)->transition($applicant, $paid >= $applicant->initial_payment_amount ? PmbmStatus::PaymentConfirmed : PmbmStatus::WaitingPayment, $actor);
                }
            } elseif ($applicant->status === PmbmStatus::PaymentVerification && ! $applicant->payments()->where('status', 'pending')->exists()) {
                app(WorkflowService::class)->transition($applicant, PmbmStatus::WaitingPayment, $actor);
            }
            activity('pmbm')->causedBy($actor)->performedOn($applicant)->withProperties(['payment_id' => $payment->id, 'approved' => $approved])->log('Pembayaran PMBM diverifikasi.');
            return $applicant->refresh();
        });
    }
}
