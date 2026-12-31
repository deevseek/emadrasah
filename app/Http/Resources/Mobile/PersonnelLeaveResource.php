<?php

declare(strict_types=1);

namespace App\Http\Resources\Mobile;

use App\Enums\Hrd\LeaveType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class PersonnelLeaveResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'personnel' => [
                'id' => $this->personnel_id,
                'full_name' => $this->whenLoaded('personnel', fn () => $this->personnel?->full_name),
            ],
            'leave_type' => $this->leave_type?->value ?? $this->leave_type,
            'leave_type_label' => $this->leave_type instanceof LeaveType ? $this->leave_type->label() : null,
            'start_date' => $this->start_date?->toDateString(),
            'end_date' => $this->end_date?->toDateString(),
            'status' => $this->status,
            'reason' => $this->reason,
            'rejection_note' => $this->rejection_note,
            'approved_at' => $this->approved_at?->toIso8601String(),
            'approved_by' => $this->whenLoaded('approver', fn () => $this->approver?->only(['id', 'name'])),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
