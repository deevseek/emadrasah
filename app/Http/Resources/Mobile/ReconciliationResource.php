<?php

declare(strict_types=1);

namespace App\Http\Resources\Mobile;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ReconciliationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $bankReference = $this->provider_reference ?: $this->external_id;
        $payment = \App\Models\Finance\StudentPayment::query()
            ->where('bank_reference', $bankReference)
            ->first();

        return [
            'id' => $this->id,
            'provider' => $this->provider,
            'external_id' => $this->external_id,
            'provider_reference' => $this->provider_reference,
            'partner_reference' => $this->partner_reference,
            'transaction_type' => $this->transaction_type,
            'amount' => (float) $this->amount,
            'status' => $this->status,
            'status_label' => match ($this->status) {
                'matched' => 'Direkonsiliasi',
                'unmatched' => 'Belum dikelola',
                'pending' => 'Menunggu',
                'needs_review' => 'Perlu tinjauan',
                'refunded' => 'Dikembalikan',
                'cancelled' => 'Dibatalkan',
                'failed' => 'Gagal',
                'not_found' => 'Tidak ditemukan',
                default => $this->status,
            },
            'occurred_at' => $this->occurred_at?->toIso8601String(),
            'reconciled_at' => $this->reconciled_at?->toIso8601String(),
            'virtual_account_last4' => $this->virtual_account_number === null
                ? null
                : '****'.substr((string) $this->virtual_account_number, -4),
            'payment' => $payment === null ? null : [
                'id' => $payment->id,
                'payment_number' => $payment->payment_number,
                'amount' => (float) $payment->amount,
                'status' => $payment->status,
                'student_id' => $payment->student_id,
            ],
        ];
    }
}