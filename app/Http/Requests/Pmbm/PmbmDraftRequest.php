<?php

declare(strict_types=1);

namespace App\Http\Requests\Pmbm;

use Illuminate\Foundation\Http\FormRequest;

final class PmbmDraftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'academic_year_id' => ['required', 'exists:academic_years,id'],
            'full_name' => ['nullable', 'string', 'max:200'],
            'nickname' => ['nullable', 'string', 'max:100'],
            'nik' => ['nullable', 'string', 'max:30'],
            'nisn' => ['nullable', 'string', 'max:30'],
            'citizenship' => ['nullable', 'in:wni,wna'],
            'gender' => ['nullable', 'in:male,female'],
            'birth_place' => ['nullable', 'string', 'max:150'],
            'birth_date' => ['nullable', 'date', 'before:today'],
            'religion' => ['nullable', 'string', 'max:50'],
            'aspiration' => ['nullable', 'string', 'max:100'],
            'child_order' => ['nullable', 'integer', 'min:1', 'max:99'],
            'sibling_count' => ['nullable', 'integer', 'min:0', 'max:99'],
            'parent_email' => ['nullable', 'email', 'max:255'],
            'parent_phone' => ['nullable', 'string', 'max:30'],
            'consent' => ['nullable', 'accepted'],
        ];
    }
}