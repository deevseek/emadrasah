<?php

declare(strict_types=1);

namespace App\Models\Pmbm;

use App\Enums\Pmbm\{PaymentStage, PaymentStatus};
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PmbmPayment extends Model
{
    protected $fillable = ['pmbm_applicant_id', 'payment_stage', 'amount', 'payment_method', 'reference_number', 'proof_path', 'paid_at', 'status', 'verification_note', 'received_by', 'verified_by', 'verified_at'];

    protected static function booted(): void
    {
        static::creating(function (self $payment): void {
            if (
                empty($payment->pmbm_applicant_id)
                && ! empty($payment->applicant_id)
                && \Illuminate\Support\Facades\Schema::hasColumn('pmbm_payments', 'pmbm_applicant_id')
            ) {
                $payment->pmbm_applicant_id = $payment->applicant_id;
            }

            if (
                empty($payment->method)
                && ! empty($payment->payment_method)
                && \Illuminate\Support\Facades\Schema::hasColumn('pmbm_payments', 'method')
            ) {
                $payment->method = $payment->payment_method;
            }
        });
    }

    public function getApplicantIdAttribute(): mixed
    {
        return $this->pmbm_applicant_id;
    }

    protected function casts(): array
    {
        return ['payment_stage' => PaymentStage::class, 'status' => PaymentStatus::class, 'amount' => 'decimal:2', 'paid_at' => 'datetime', 'verified_at' => 'datetime'];
    }

    public function applicant(): BelongsTo { return $this->belongsTo(PmbmApplicant::class, 'pmbm_applicant_id'); }
    public function receiver(): BelongsTo { return $this->belongsTo(User::class, 'received_by'); }
    public function verifier(): BelongsTo { return $this->belongsTo(User::class, 'verified_by'); }
}
