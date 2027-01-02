<?php

declare(strict_types=1);

namespace App\Http\Resources\Mobile;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TeacherConsultationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'student_id' => $this->student_id,
            'student_name' => $this->student?->full_name,
            'classroom_id' => $this->classroom_id,
            'classroom_name' => $this->classroom?->display_name,
            'teacher_user_id' => $this->teacher_user_id,
            'teacher_name' => $this->teacher?->name,
            'last_message_at' => $this->last_message_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i'),
            'unread_count' => (int) ($this->unread_count ?? 0),
            'messages_count' => $this->when(isset($this->messages_count), (int) $this->messages_count),
        ];
    }
}