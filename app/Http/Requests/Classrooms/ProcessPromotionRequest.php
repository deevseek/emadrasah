<?php

declare(strict_types=1);

namespace App\Http\Requests\Classrooms;

use Illuminate\Foundation\Http\FormRequest;

class ProcessPromotionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('classrooms.promote') ?? false;
    }

    public function rules(): array
    {
        return [
            'confirmation' => ['required', 'accepted'],
        ];
    }

    public function attributes(): array
    {
        return ['confirmation' => 'konfirmasi'];
    }
}