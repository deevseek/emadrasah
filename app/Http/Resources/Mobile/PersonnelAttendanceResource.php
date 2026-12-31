<?php

declare(strict_types=1);

namespace App\Http\Resources\Mobile;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class PersonnelAttendanceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'personnel' => [
                'id' => $this->personnel_id,
                'full_name' => $this->whenLoaded('personnel', fn () => $this->personnel?->full_name),
            ],
            'attendance_date' => $this->attendance_date?->toDateString(),
            'shift_number' => $this->shift_number,
            'check_in_time' => $this->check_in_time?->format('H:i:s'),
            'check_out_time' => $this->check_out_time?->format('H:i:s'),
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'method' => $this->method,
            'late_minutes' => (int) $this->late_minutes,
            'overtime_minutes' => (int) $this->overtime_minutes,
            'check_in_distance' => $this->check_in_distance !== null ? (float) $this->check_in_distance : null,
            'check_out_distance' => $this->check_out_distance !== null ? (float) $this->check_out_distance : null,
            'requires_review' => (bool) $this->requires_review,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
