<?php

declare(strict_types=1);

namespace App\Http\Resources\Mobile;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class PaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'payment_number' => $this->payment_number,
            'student' => $this->whenLoaded('student', fn () => $this->student === null ? null : [
                'id' => $this->student->id,
                'full_name' => $this->student->full_name,
            ]),
            'invoice' => $this->whenLoaded('invoice', fn () => $this->invoice === null ? null : [
                'id' => $this->invoice->id,
                'invoice_number' => $this->invoice->invoice_number,
                'student_id' => $this->invoice->student_id,
            ]),
            'amount' => (float) $this->amount,
            'status' => $this->status,
            'status_label' => match ($this->status) {
                'succeeded' => 'Sukses',
                'pending' => 'Menunggu',
                'failed' => 'Gagal',
                'cancelled' => 'Dibatalkan',
                default => $this->status,
            },
            'payment_method' => $this->payment_method,
            'method_label' => match ($this->payment_method) {
                'cash' => 'Tunai',
                'bank_transfer' => 'Transfer bank',
                'bri_briva' => 'BRIVA BRI',
                'bri_qris' => 'QRIS BRI',
                default => $this->payment_method,
            },
            'bank_provider' => $this->bank_provider,
            'bank_reference' => $this->bank_reference,
            'source' => $this->source,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'note' => data_get($this->metadata, 'note'),
            'recorded_by' => $this->whenLoaded('creator', fn () => $this->creator?->name),
        ];
    }
}