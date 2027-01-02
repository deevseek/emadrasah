<?php

declare(strict_types=1);

namespace App\Http\Resources\Mobile;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PromotionRowResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'student_id' => $this->student_id,
            'student_name' => $this->student?->full_name,
            'action' => $this->action,
            'action_label' => config('classrooms.promotion_actions.'.$this->action, $this->action),
            'status' => $this->status,
            'source_classroom_id' => $this->source_classroom_id,
            'source_classroom_name' => $this->sourceClassroom?->display_name,
            'target_classroom_id' => $this->target_classroom_id,
            'target_classroom_name' => $this->targetClassroom?->display_name,
            'messages' => $this->messages ?? [],
        ];
    }
}