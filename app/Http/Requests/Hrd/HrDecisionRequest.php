<?php

declare(strict_types=1);

namespace App\Http\Requests\Hrd;

use Illuminate\Foundation\Http\FormRequest;

class HrDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'rejection_note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function after(): array
    {
        return [function ($validator): void {
            if ($this->route('action') === 'reject' && ! $this->filled('rejection_note')) {
                $validator->errors()->add('rejection_note', 'Alasan penolakan wajib diisi.');
            }
        }];
    }
}
