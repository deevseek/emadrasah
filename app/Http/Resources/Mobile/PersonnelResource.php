<?php

declare(strict_types=1);

namespace App\Http\Resources\Mobile;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class PersonnelResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $sensitive = $request?->user()?->can('personnel.view-sensitive') === true;

        return [
            'id' => $this->id,
            'full_name' => $this->full_name,
            'position' => $this->position,
            'employment_status' => $this->employment_status,
            'employment_status_label' => $this->employment_status_label,
            'gender' => $this->gender,
            'gender_label' => $this->gender_label,
            'is_active' => (bool) $this->is_active,
            'has_account' => $this->hasAccount(),
            'account_status_label' => $this->account_status_label,
            'payroll_enabled' => (bool) $this->payroll_enabled,
            'default_shift_number' => $this->default_shift_number,
            'rank_grade' => $this->rank_grade,
            'last_education' => $this->last_education,
            'certification_status' => $this->certification_status,
            'initials' => $this->initials,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ] + ($sensitive ? [
            'nip' => $this->nip,
            'external_employee_id' => $this->external_employee_id,
            'birth_place' => $this->birth_place,
            'birth_date' => $this->birth_date?->toDateString(),
            'phone' => $this->phone,
            'email' => $this->email,
            'bank_name' => $this->bank_name,
            'bank_account_number' => $this->bank_account_number,
        ] : []);
    }
}
