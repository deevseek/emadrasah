<?php

declare(strict_types=1);

namespace App\Http\Resources\Mobile;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ParentPaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'payment_number' => $this->payment_number,
            'invoice_number' => $this->invoice?->invoice_number,
            'payment_method' => $this->payment_method,
            'payment_method_label' => match ((string) $this->payment_method) {
                'bri_briva' => 'BRIVA BRI',
                'bri_qris' => 'QRIS BRI',
                'transfer' => 'Transfer bank',
                'qris' => 'QRIS',
                'cash' => 'Tunai',
                default => str_replace('_', ' ', (string) $this->payment_method),
            },
            'amount' => (float) $this->amount,
            'paid_at' => $this->paid_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i'),
            'status' => $this->status,
            'status_label' => match ($this->status) {
                'succeeded' => 'Sukses',
                'pending' => 'Menunggu',
                'failed' => 'Gagal',
                'refunded' => 'Dikembalikan',
                default => (string) $this->status,
            },
            'source' => $this->source,
            'receipt_available' => filled($this->receipt_snapshot) || filled($this->receipt_generated_at),
        ];
    }
}
