<?php

declare(strict_types=1);

namespace App\Http\Resources\Mobile;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StudentAttendanceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'date' => $this->attendance_date?->toDateString(),
            'status' => $this->status?->value ?? $this->status,
            'status_label' => $this->status instanceof \App\Enums\AttendanceStatus
                ? $this->status->label()
                : config("attendances.statuses.{$this->status}", (string) $this->status),
            'source' => $this->source,
            'student_id' => $this->student_id,
            'student_name' => $this->student?->full_name,
            'classroom_id' => $this->classroom_id,
            'classroom_name' => $this->classroom?->display_name,
            'notes' => $this->notes,
            'recorded_at' => $this->created_at?->toIso8601String(),
        ];
    }
}