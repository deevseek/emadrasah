<?php

declare(strict_types=1);

namespace App\Http\Requests\Hrd;

use App\Models\PersonnelPayroll;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePayrollBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('personnel-payroll.create') === true;
    }

    public function rules(): array
    {
        return [
            'payroll_ids' => ['required', 'array', 'min:1', 'max:100', 'distinct'],
            'payroll_ids.*' => ['required', 'integer', Rule::exists('personnel_payrolls', 'id')],
        ];
    }
}
