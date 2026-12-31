<?php

declare(strict_types=1);

namespace App\Http\Requests\Hrd;

use Illuminate\Foundation\Http\FormRequest;

class AttendanceChallengeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('personnel-attendance.check') === true;
    }

    public function rules(): array
    {
        return [
            'action' => ['required', 'in:check_in,check_out'],
            'device_uuid' => ['nullable', 'uuid'],
            'device_name' => ['nullable', 'string', 'max:100'],
            'browser' => ['nullable', 'string', 'max:80'],
            'platform' => ['nullable', 'string', 'max:80'],
        ];
    }
}
