<?php

declare(strict_types=1);

namespace App\Http\Resources\Mobile;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StudentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $sensitive = (bool) $request->user()?->can('students.view-sensitive');

        return [
            'id' => $this->id,
            'full_name' => $this->full_name,
            'initials' => $this->initials,
            'age_label' => $this->age_label,
            'gender' => $this->gender,
            'gender_label' => $this->gender_label,
            'birth_place' => $this->birth_place,
            'birth_date' => $this->birth_date?->toDateString(),
            'nisn' => $this->nisn,
            'class_name' => $this->getCurrentClassroomNameAttribute(),
            'status' => $this->status,
            'status_label' => $this->status_label,
            'guardian_name' => $this->parent_or_guardian_name,
            'nis' => $sensitive ? $this->nik : null,
            'address' => $sensitive ? $this->address : null,
            'phone' => $sensitive ? $this->phone : null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}