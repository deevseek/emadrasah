<?php

declare(strict_types=1);

namespace App\Models\Finance;

use App\Models\PmbmApplicant;
use App\Models\PmbmPayment;
use Illuminate\Database\Eloquent\Model;

class StudentPayment extends Model
{
    protected $table = 'student_payments';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'paid_at' => 'datetime',
            'metadata' => 'array',
            'receipt_snapshot' => 'array',
            'receipt_generated_at' => 'datetime',
        ];
    }

    public function student()
    {
        return $this->belongsTo(\App\Models\Student::class);
    }

    public function invoice()
    {
        return $this->belongsTo(StudentInvoice::class);
    }

    public function pmbmApplicant()
    {
        return $this->belongsTo(PmbmApplicant::class, 'pmbm_applicant_id');
    }

    public function pmbmPayment()
    {
        return $this->belongsTo(PmbmPayment::class, 'pmbm_payment_id');
    }

    public function creator()
    {
        return $this->belongsTo(\App\Models\User::class, 'created_by');
    }

    public function receiptDeliveries()
    {
        return $this->hasMany(PaymentReceiptDelivery::class, 'student_payment_id');
    }

    public function getIsPmbmAttribute(): bool
    {
        return $this->source === 'pmbm' || $this->pmbm_payment_id !== null;
    }

    public function getPayerNameAttribute(): string
    {
        return $this->student?->full_name
            ?? $this->pmbmApplicant?->full_name
            ?? (string) data_get($this->metadata, 'applicant_name', '—');
    }

    public function getReferenceLabelAttribute(): string
    {
        if ($this->invoice?->invoice_number) {
            return $this->invoice->invoice_number;
        }

        $regNumber = $this->pmbmApplicant?->registration_number
            ?? data_get($this->metadata, 'registration_number');

        if ($this->is_pmbm) {
            return $regNumber ? 'PMBM · '.$regNumber : 'PMBM';
        }

        return '—';
    }
}