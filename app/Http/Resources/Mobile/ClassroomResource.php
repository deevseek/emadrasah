<?php

declare(strict_types=1);

namespace App\Http\Resources\Mobile;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ClassroomResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'display_name' => $this->display_name,
            'grade_level' => $this->grade_level?->name,
            'academic_year' => $this->academicYear?->name,
            'homeroom' => $this->homeroomPersonnel?->full_name,
            'homeroom_nip' => $this->homeroomPersonnel?->nip,
            'student_count' => $this->student_count,
            'capacity' => $this->capacity,
            'capacity_label' => $this->capacity_label,
            'is_over_capacity' => (bool) $this->is_over_capacity,
            'is_active' => (bool) $this->is_active,
        ];
    }
}