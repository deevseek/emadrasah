<?php

declare(strict_types=1);

namespace App\Http\Requests\Pmbm;

use Illuminate\Foundation\Http\FormRequest;

class SubmitApplicantRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'full_name' => ['required', 'string', 'max:200'],
            'nickname' => ['nullable', 'string', 'max:100'],
            'nik' => ['nullable', 'digits:16'],
            'nisn' => ['nullable', 'string', 'max:30'],
            'gender' => ['required', 'in:male,female'],
            'birth_place' => ['nullable', 'string', 'max:150'],
            'birth_date' => ['required', 'date', 'before:today'],
            'religion' => ['nullable', 'string', 'max:60'],
            'previous_school' => ['nullable', 'string', 'max:200'],
            'family_card_number' => ['nullable', 'digits:16'],
            'head_of_family' => ['nullable', 'string', 'max:200'],
            'guardian_name' => ['required', 'string', 'max:200'],
            'guardian_phone' => ['required', 'string', 'max:30'],
            'guardian_email' => ['nullable', 'email', 'max:255'],
            'address' => ['required', 'string', 'max:2000'],
            'address_detail' => ['nullable', 'array:rt,rw,village,district,city,province,postal_code'],
            'address_detail.rt' => ['nullable', 'string', 'max:5'],
            'address_detail.rw' => ['nullable', 'string', 'max:5'],
            'address_detail.village' => ['nullable', 'string', 'max:100'],
            'address_detail.district' => ['nullable', 'string', 'max:100'],
            'address_detail.city' => ['nullable', 'string', 'max:100'],
            'address_detail.province' => ['nullable', 'string', 'max:100'],
            'address_detail.postal_code' => ['nullable', 'string', 'max:10'],
            'father_name' => ['nullable', 'string', 'max:200'],
            'mother_name' => ['nullable', 'string', 'max:200'],
            'father' => ['nullable', 'array:status,nik,education,occupation,income,phone'],
            'mother' => ['nullable', 'array:status,nik,education,occupation,income,phone'],
            'guardian' => ['nullable', 'array:same_as,nik,relationship,education,occupation,income,phone'],
            'father.status' => ['nullable', 'in:alive,deceased,unknown'],
            'mother.status' => ['nullable', 'in:alive,deceased,unknown'],
            'father.nik' => ['nullable', 'digits:16'],
            'mother.nik' => ['nullable', 'digits:16'],
            'guardian.nik' => ['nullable', 'digits:16'],
            'father.education' => ['nullable', 'string', 'max:100'],
            'mother.education' => ['nullable', 'string', 'max:100'],
            'guardian.education' => ['nullable', 'string', 'max:100'],
            'father.occupation' => ['nullable', 'string', 'max:100'],
            'mother.occupation' => ['nullable', 'string', 'max:100'],
            'guardian.occupation' => ['nullable', 'string', 'max:100'],
            'father.income' => ['nullable', 'string', 'max:100'],
            'mother.income' => ['nullable', 'string', 'max:100'],
            'guardian.income' => ['nullable', 'string', 'max:100'],
            'father.phone' => ['nullable', 'string', 'max:30'],
            'mother.phone' => ['nullable', 'string', 'max:30'],
            'guardian.phone' => ['nullable', 'string', 'max:30'],
            'guardian.relationship' => ['nullable', 'string', 'max:100'],
            'guardian.same_as' => ['nullable', 'in:father,mother,other'],
            'previous_school_address' => ['nullable', 'string', 'max:500'],
            'special_needs' => ['nullable', 'string', 'max:200'],
            'health_note' => ['nullable', 'string', 'max:2000'],
            'allergies' => ['nullable', 'string', 'max:1000'],
            'child_order' => ['nullable', 'integer', 'between:1,30'],
            'sibling_count' => ['nullable', 'integer', 'between:0,30'],
            'nationality' => ['nullable', 'in:WNI,WNA'],
            'consent' => ['accepted'],
            'documents' => ['nullable', 'array'],
            'documents.*' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ];
    }
}
