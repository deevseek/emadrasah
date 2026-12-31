<?php

declare(strict_types=1);

namespace App\Http\Resources\Mobile;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class InvoiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $student = $this->student;
        $classroom = $student?->activeClassroomMembership?->classroom;

        return [
            'id' => $this->id,
            'invoice_number' => $this->invoice_number,
            'status' => $this->status,
            'status_label' => match ($this->status) {
                'issued', 'open' => 'Belum lunas',
                'partial' => 'Belum lunas (sebagian)',
                'overdue' => 'Terlambat',
                'paid' => 'Lunas',
                'cancelled' => 'Dibatalkan',
                default => $this->status,
            },
            'student' => $student === null ? null : [
                'id' => $student->id,
                'full_name' => $student->full_name,
                'classroom' => $classroom?->display_name,
            ],
            'academic_year' => $this->whenLoaded('academicYear', fn () => $this->academicYear?->name),
            'semester' => $this->whenLoaded('semester', fn () => $this->semester?->name),
            'billing_month' => $this->billing_month?->toDateString(),
            'issue_date' => $this->issue_date?->toDateString(),
            'due_date' => $this->due_date?->toDateString(),
            'total' => (float) $this->total,
            'paid_amount' => (float) $this->paid_amount,
            'outstanding_amount' => (float) $this->outstanding_amount,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item) => [
                'id' => $item->id,
                'description' => $item->description,
                'fee_type' => $item->feeType === null ? null : [
                    'id' => $item->feeType->id,
                    'code' => $item->feeType->code,
                    'name' => $item->feeType->name,
                ],
                'qty' => (int) $item->qty,
                'unit_amount' => (float) $item->unit_amount,
                'amount' => (float) $item->amount,
            ])->values()),
            'payments' => $this->whenLoaded('payments', fn () => $this->payments->map(fn ($payment) => [
                'id' => $payment->id,
                'payment_number' => $payment->payment_number,
                'amount' => (float) $payment->amount,
                'status' => $payment->status,
                'paid_at' => $payment->paid_at?->toIso8601String(),
            ])->values()),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
        ];
    }
}