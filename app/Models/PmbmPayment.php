<?php

declare(strict_types=1);

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Support\\Facades\\Schema;

class PmbmPayment extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['paid_at' => 'datetime', 'verified_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $payment): void {
            if (
                ! empty($payment->pmbm_applicant_id)
                && Schema::hasColumn('pmbm_payments', 'applicant_id')
                && empty($payment->applicant_id)
            ) {
                $payment->applicant_id = $payment->pmbm_applicant_id;
            }
        });
    }
}
