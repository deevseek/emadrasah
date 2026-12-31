<?php

declare(strict_types=1);

namespace App\Http\Resources\Mobile;

use App\Enums\Hrd\LeaveType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ParentLeaveResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $type = LeaveType::tryFrom((string) $this->leave_type);

        return [
            'id' => $this->id,
            'student_id' => $this->student_id,
            'leave_type' => $this->leave_type,
            'leave_type_label' => $type?->label() ?? ucfirst((string) $this->leave_type),
            'start_date' => $this->start_date?->toDateString(),
            'end_date' => $this->end_date?->toDateString(),
            'reason' => $this->reason,
            'status' => $this->status,
            'status_label' => match ($this->status) {
                'pending' => 'Menunggu persetujuan',
                'approved' => 'Disetujui',
                'rejected' => 'Ditolak',
                'cancelled' => 'Dibatalkan',
                default => (string) $this->status,
            },
            'submitted_at' => $this->submitted_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i'),
            'reviewed_at' => $this->reviewed_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i'),
            'reviewer_note' => $this->reviewer_note,
        ];
    }
}
