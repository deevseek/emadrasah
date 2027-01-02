<?php

declare(strict_types=1);

namespace App\Http\Requests\Personnel;

use Illuminate\Foundation\Http\FormRequest;

class ExportPersonnelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('personnel.export') ?? false;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:200'],
            'gender' => ['nullable', 'string', 'max:50'],
            'employment_status' => ['nullable', 'string', 'max:100'],
            'position' => ['nullable', 'string', 'max:255'],
            'certification_status' => ['nullable', 'string', 'max:100'],
            'active' => ['nullable', 'boolean'],
            'account' => ['nullable', 'in:connected,none'],
        ];
    }
}