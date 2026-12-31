<?php

declare(strict_types=1);

namespace App\Http\Resources\Mobile;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class PayrollBatchResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'batch_number' => $this->batch_number,
            'payroll_period' => $this->payroll_period,
            'total_records' => (int) $this->total_records,
            'total_amount' => (float) $this->total_amount,
            'status' => $this->status,
            'created_by' => $this->whenLoaded('createdBy', fn () => $this->createdBy?->only(['id', 'name'])),
            'approved_by' => $this->whenLoaded('approvedBy', fn () => $this->approvedBy?->only(['id', 'name'])),
            'executed_by' => $this->whenLoaded('executedBy', fn () => $this->executedBy?->only(['id', 'name'])),
            'approved_at' => $this->approved_at?->toIso8601String(),
            'executed_at' => $this->executed_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'disbursements' => $this->whenLoaded('disbursements', fn () => $this->disbursements->map(fn ($disbursement) => [
                'id' => $disbursement->id,
                'personnel_id' => $disbursement->personnel_id,
                'personnel_name' => $disbursement->personnel?->full_name,
                'amount' => (float) $disbursement->amount,
                'status' => $disbursement->status,
                'provider' => $disbursement->provider,
                'completed_at' => $disbursement->completed_at?->toIso8601String(),
            ])),
        ];
    }
}
