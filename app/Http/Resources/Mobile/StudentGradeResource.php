<?php

declare(strict_types=1);

namespace App\Http\Resources\Mobile;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StudentGradeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'student_id' => $this->student_id,
            'student_name' => $this->student?->full_name,
            'classroom_id' => $this->classroom_id,
            'subject_id' => $this->academic_subject_id,
            'subject_name' => $this->subject?->name,
            'semester_id' => $this->semester_id,
            'score' => (float) $this->score,
            'predicate' => $this->predicate,
            'notes' => $this->notes,
        ];
    }
}