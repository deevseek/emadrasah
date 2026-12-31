<?php

declare(strict_types=1);

namespace App\Http\Resources\Mobile;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class CashAdvanceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'cash_advance_number' => $this->cash_advance_number,
            'personnel' => [
                'id' => $this->personnel_id,
                'full_name' => $this->whenLoaded('personnel', fn () => $this->personnel?->full_name),
            ],
            'amount' => (float) $this->amount,
            'remaining_amount' => (float) $this->remaining_amount,
            'installment_amount' => (float) $this->installment_amount,
            'installment_type' => $this->installment_type,
            'reason' => $this->reason,
            'note' => $this->note,
            'status' => $this->status,
            'request_date' => $this->request_date?->toDateString(),
            'approved_at' => $this->approved_at?->toIso8601String(),
            'rejected_at' => $this->rejected_at?->toIso8601String(),
            'disbursed_at' => $this->disbursed_at?->toIso8601String(),
            'disbursement_date' => $this->disbursement_date?->toDateString(),
            'payments' => $this->whenLoaded('payments', fn () => $this->payments->map(fn ($payment) => [
                'id' => $payment->id,
                'amount' => (float) $payment->amount,
                'method' => $payment->method,
                'payment_date' => $payment->payment_date?->toDateString(),
                'payroll_id' => $payment->payroll_id,
            ])),
        ];
    }
}
