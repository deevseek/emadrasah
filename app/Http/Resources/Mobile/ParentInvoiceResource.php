<?php

declare(strict_types=1);

namespace App\Http\Resources\Mobile;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ParentInvoiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'invoice_number' => $this->invoice_number,
            'academic_year' => $this->academicYear?->name,
            'semester' => $this->semester?->name,
            'billing_month' => $this->billing_month?->format('Y-m'),
            'issue_date' => $this->issue_date?->toDateString(),
            'due_date' => $this->due_date?->toDateString(),
            'subtotal' => (float) $this->subtotal,
            'discount' => (float) $this->discount,
            'penalty' => (float) $this->penalty,
            'total' => (float) $this->total,
            'paid_amount' => (float) $this->paid_amount,
            'outstanding_amount' => (float) $this->outstanding_amount,
            'status' => $this->status,
            'status_label' => match ($this->status) {
                'open' => 'Belum lunas',
                'partial' => 'Belum lunas (sebagian)',
                'overdue' => 'Jatuh tempo',
                'paid' => 'Lunas',
                'cancelled' => 'Dibatalkan',
                default => (string) $this->status,
            },
        ];
    }
}
