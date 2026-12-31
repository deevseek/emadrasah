<?php

declare(strict_types=1);

namespace App\Http\Resources\Mobile;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class PersonnelPayrollResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'personnel' => [
                'id' => $this->personnel_id,
                'full_name' => $this->whenLoaded('personnel', fn () => $this->personnel?->full_name),
            ],
            'period_start' => $this->period_start?->toDateString(),
            'period_end' => $this->period_end?->toDateString(),
            'pay_date' => $this->pay_date?->toDateString(),
            'monthly_salary' => (float) $this->monthly_salary,
            'base_salary' => (float) $this->base_salary,
            'attendance_days' => (int) $this->attendance_days,
            'daily_salary' => (float) $this->daily_salary,
            'calculation_method' => $this->calculation_method,
            'allowance' => (float) $this->allowance,
            'deduction' => (float) $this->deduction,
            'late_deduction' => (float) $this->late_deduction,
            'cash_advance_deduction' => (float) $this->cash_advance_deduction,
            'total' => (float) $this->total,
            'status' => $this->status,
            'note' => $this->note,
            'attendance_summary' => $this->attendance_summary,
            'created_by' => $this->whenLoaded('createdBy', fn () => $this->createdBy?->only(['id', 'name'])),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
