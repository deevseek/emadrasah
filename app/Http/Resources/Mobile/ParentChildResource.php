<?php

declare(strict_types=1);

namespace App\Http\Resources\Mobile;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ParentChildResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $link = $this->relationLoaded('guardianLink') ? $this->guardianLink : ($this->pivot ?? null);

        return [
            'id' => $this->id,
            'full_name' => $this->full_name,
            'initials' => $this->initials,
            'nisn' => $this->nisn,
            'gender' => $this->gender,
            'gender_label' => $this->gender_label,
            'birth_date' => $this->birth_date?->toDateString(),
            'class_name' => $this->getCurrentClassroomNameAttribute(),
            'academic_year' => $this->activeClassroomMembership?->classroom?->academicYear?->name,
            'relationship' => $link?->relationship,
            'is_primary' => (bool) ($link?->is_primary ?? false),
            'capabilities' => [
                'can_view_academic' => (bool) ($link?->can_view_academic ?? true),
                'can_view_finance' => (bool) ($link?->can_view_finance ?? true),
                'can_request_leave' => (bool) ($link?->can_request_leave ?? true),
            ],
        ];
    }
}
