<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pmbm;

use App\Enums\PmbmStatus;
use App\Http\Controllers\Controller;
use App\Models\PmbmApplicant;
use App\Models\SchoolProfile;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class DocumentController extends Controller
{
    public function publicReceipt(Request $request, PmbmApplicant $applicant)
    {
        $this->checkToken($request, $applicant);
        return $this->render($applicant, 'receipt');
    }

    public function publicApplication(Request $request, PmbmApplicant $applicant)
    {
        $this->checkToken($request, $applicant);
        return $this->render($applicant, 'application');
    }

    public function publicAcceptance(Request $request, PmbmApplicant $applicant)
    {
        if (! $request->hasValidSignature()) $this->checkToken($request, $applicant);
        abort_unless(in_array($applicant->status, [PmbmStatus::Accepted, PmbmStatus::Enrolled], true), 404);
        return $this->render($applicant, 'acceptance');
    }

    public function adminReceipt(PmbmApplicant $applicant)
    {
        abort_unless(request()->user()?->can('pmbm.document-output.download'), 403);
        return $this->render($applicant, 'receipt');
    }
    public function adminApplication(PmbmApplicant $applicant)
    {
        abort_unless(request()->user()?->can('pmbm.document-output.download'), 403);
        return $this->render($applicant, 'application');
    }
    public function adminAcceptance(PmbmApplicant $applicant)
    {
        abort_unless(request()->user()?->can('pmbm.document-output.download'), 403);
        abort_unless(in_array($applicant->status, [PmbmStatus::Accepted, PmbmStatus::Enrolled], true), 404);
        return $this->render($applicant, 'acceptance');
    }

    public function verify(string $code)
    {
        $type = request('type');
        abort_unless(in_array($type, ['receipt', 'acceptance'], true), 404);
        $applicant = PmbmApplicant::query()->where('registration_number', request('number'))->first();
        $valid = $applicant && hash_equals($this->code($applicant, $type), $code)
            && ($type === 'receipt' || in_array($applicant->status, [PmbmStatus::Accepted, PmbmStatus::Enrolled], true));
        return view('pmbm.public.verify', ['valid' => $valid, 'number' => $valid ? $applicant->registration_number : null]);
    }

    private function checkToken(Request $request, PmbmApplicant $applicant): void
    {
        abort_unless(hash_equals($applicant->status_token_hash, hash('sha256', (string) $request->query('token'))), 404);
    }

    private function code(PmbmApplicant $applicant, string $type): string
    {
        return strtoupper(substr(hash_hmac('sha256', $type.'|'.$applicant->registration_number, (string) config('app.key')), 0, 16));
    }

    private function applicationFormData(PmbmApplicant $applicant): array
    {
        $legacy = $applicant->data ?? [];
        $identity = $applicant->identity_data ?? [];
        $address = $applicant->address_data ?? [];
        $father = $applicant->father_data ?? [];
        $mother = $applicant->mother_data ?? [];
        $guardian = $applicant->guardian_data ?? [];
        $additional = $applicant->additional_data ?? [];

        $pick = static function (mixed ...$values): mixed {
            foreach ($values as $value) {
                if (! blank($value)) {
                    return $value;
                }
            }

            return '—';
        };
        $date = static function (mixed $value): ?\Illuminate\Support\Carbon {
            return blank($value) ? null : \Illuminate\Support\Carbon::parse($value);
        };

        $fatherName = $pick($father['name'] ?? null, data_get($legacy, 'father_name'), data_get($legacy, 'father.name'));
        $motherName = $pick($mother['name'] ?? null, data_get($legacy, 'mother_name'), data_get($legacy, 'mother.name'));
        $guardianType = data_get($legacy, 'guardian_type', $guardian['same_as'] ?? null);
        $sameParent = $guardianType === 'father' ? $father : ($guardianType === 'mother' ? $mother : []);
        $sameParentLegacyKey = in_array($guardianType, ['father', 'mother'], true) ? $guardianType : '__none__';
        $guardianName = $pick(
            $applicant->guardian_name,
            data_get($legacy, 'guardian_name'),
            $guardianType === 'father' ? $fatherName : null,
            $guardianType === 'mother' ? $motherName : null,
        );

        $gender = $pick($applicant->gender, data_get($legacy, 'gender'));
        $gender = in_array(strtolower((string) $gender), ['male', 'laki-laki', 'laki laki'], true)
            ? 'Laki-laki'
            : (in_array(strtolower((string) $gender), ['female', 'perempuan'], true) ? 'Perempuan' : $gender);
        $nationality = strtoupper((string) $pick(
            $identity['nationality'] ?? null,
            data_get($legacy, 'nationality'),
            $applicant->citizenship, data_get($legacy, 'citizenship'),
        ));

        return [
            'full_name' => $pick($applicant->full_name, data_get($legacy, 'full_name')),
            'nickname' => $pick($applicant->nickname, data_get($legacy, 'nickname')),
            'nik' => $pick($applicant->nik, data_get($legacy, 'nik')),
            'nisn' => $pick($applicant->nisn, data_get($legacy, 'nisn')),
            'gender' => $gender,
            'birth_place' => $pick($applicant->birth_place, data_get($legacy, 'birth_place')),
            'birth_date' => $date($applicant->birth_date ?? data_get($legacy, 'birth_date')),
            'religion' => $pick($applicant->religion, data_get($legacy, 'religion')),
            'nationality' => $nationality === 'WNI' || $nationality === 'WNA' ? $nationality : 'WNI',
            'child_order' => $pick($identity['child_order'] ?? null, $applicant->child_order, data_get($legacy, 'child_order')),
            'sibling_count' => $pick($identity['sibling_count'] ?? null, $applicant->sibling_count, data_get($legacy, 'sibling_count')),
            'aspiration' => $pick($applicant->aspiration, data_get($legacy, 'aspiration')),
            'previous_school' => $pick($applicant->previous_school, data_get($legacy, 'previous_school'), data_get($legacy, 'origin_school'), data_get($legacy, 'origin_tk_ra')),
            'origin_tk_ra' => $pick(data_get($legacy, 'origin_tk_ra')),
            'previous_school_address' => $pick($identity['previous_school_address'] ?? null, data_get($legacy, 'previous_school_address'), data_get($legacy, 'origin_school_address')),
            'family_card_number' => $pick($applicant->family_card_number, data_get($legacy, 'family_card_number')),
            'head_of_family' => $pick($applicant->head_of_family, data_get($legacy, 'head_of_family'), data_get($legacy, 'family_head_name')),
            'address' => $pick($address['address'] ?? null, data_get($legacy, 'address'), data_get($legacy, 'address_street')),
            'rt' => $pick($address['rt'] ?? null, data_get($legacy, 'rt')),
            'rw' => $pick($address['rw'] ?? null, data_get($legacy, 'rw')),
            'hamlet' => $pick($address['hamlet'] ?? null, data_get($legacy, 'hamlet')),
            'village' => $pick($address['village'] ?? null, data_get($legacy, 'village')),
            'district' => $pick($address['district'] ?? null, data_get($legacy, 'district')),
            'city' => $pick($address['city'] ?? null, data_get($legacy, 'city')),
            'province' => $pick($address['province'] ?? null, data_get($legacy, 'province')),
            'postal_code' => $pick($address['postal_code'] ?? null, data_get($legacy, 'postal_code')),
            'father_name' => $fatherName,
            'father_nik' => $pick($father['nik'] ?? null, data_get($legacy, 'father.nik'), data_get($legacy, 'father_nik')),
            'father_status' => $pick($father['status'] ?? null, data_get($legacy, 'father.status'), data_get($legacy, 'father_status')),
            'father_citizenship' => $pick($father['citizenship'] ?? null, data_get($legacy, 'father.citizenship'), data_get($legacy, 'father_citizenship')),
            'father_address' => $pick($father['address'] ?? null, data_get($legacy, 'father.address'), data_get($legacy, 'father_address')),
            'father_domicile' => $pick($father['domicile'] ?? null, data_get($legacy, 'father.domicile'), data_get($legacy, 'father_domicile')),
            'father_housing_status' => $pick($father['housing_status'] ?? null, data_get($legacy, 'father.housing_status'), data_get($legacy, 'father_housing_status')),
            'father_education' => $pick($father['education'] ?? null, data_get($legacy, 'father.education'), data_get($legacy, 'father_education')),
            'father_occupation' => $pick($father['occupation'] ?? null, $father['job'] ?? null, data_get($legacy, 'father.occupation'), data_get($legacy, 'father.job'), data_get($legacy, 'father_occupation'), data_get($legacy, 'father_job')),
            'father_income' => $pick($father['income'] ?? null, data_get($legacy, 'father.income'), data_get($legacy, 'father_income')),
            'father_phone' => $pick($father['phone'] ?? null, data_get($legacy, 'father.phone'), data_get($legacy, 'father_phone')),
            'father_birth_place' => $pick($father['birth_place'] ?? null, data_get($legacy, 'father_birth_place')),
            'father_birth_date' => $date($father['birth_date'] ?? data_get($legacy, 'father_birth_date')),
            'mother_name' => $motherName,
            'mother_nik' => $pick($mother['nik'] ?? null, data_get($legacy, 'mother.nik'), data_get($legacy, 'mother_nik')),
            'mother_status' => $pick($mother['status'] ?? null, data_get($legacy, 'mother.status'), data_get($legacy, 'mother_status')),
            'mother_citizenship' => $pick($mother['citizenship'] ?? null, data_get($legacy, 'mother.citizenship'), data_get($legacy, 'mother_citizenship')),
            'mother_address' => $pick($mother['address'] ?? null, data_get($legacy, 'mother.address'), data_get($legacy, 'mother_address')),
            'mother_domicile' => $pick($mother['domicile'] ?? null, data_get($legacy, 'mother.domicile'), data_get($legacy, 'mother_domicile')),
            'mother_housing_status' => $pick($mother['housing_status'] ?? null, data_get($legacy, 'mother.housing_status'), data_get($legacy, 'mother_housing_status')),
            'mother_education' => $pick($mother['education'] ?? null, data_get($legacy, 'mother.education'), data_get($legacy, 'mother_education')),
            'mother_occupation' => $pick($mother['occupation'] ?? null, $mother['job'] ?? null, data_get($legacy, 'mother.occupation'), data_get($legacy, 'mother.job'), data_get($legacy, 'mother_occupation'), data_get($legacy, 'mother_job')),
            'mother_income' => $pick($mother['income'] ?? null, data_get($legacy, 'mother.income'), data_get($legacy, 'mother_income')),
            'mother_phone' => $pick($mother['phone'] ?? null, data_get($legacy, 'mother.phone'), data_get($legacy, 'mother_phone')),
            'mother_birth_place' => $pick($mother['birth_place'] ?? null, data_get($legacy, 'mother_birth_place')),
            'mother_birth_date' => $date($mother['birth_date'] ?? data_get($legacy, 'mother_birth_date')),
            'guardian_name' => $guardianName,
            'guardian_relationship' => $pick($guardian['relationship'] ?? null, data_get($legacy, 'guardian.relationship'), data_get($legacy, 'guardian_relationship')),
            'guardian_nik' => $pick($guardian['nik'] ?? null, data_get($legacy, 'guardian.nik'), data_get($legacy, 'guardian_nik'), $guardianType === 'father' ? ($father['nik'] ?? data_get($legacy, 'father_nik')) : null, $guardianType === 'mother' ? ($mother['nik'] ?? data_get($legacy, 'mother_nik')) : null),
            'guardian_citizenship' => $pick($guardian['citizenship'] ?? null, data_get($legacy, 'guardian.citizenship'), data_get($legacy, 'guardian_citizenship'), $sameParent['citizenship'] ?? null, data_get($legacy, $sameParentLegacyKey.'.citizenship'), data_get($legacy, $sameParentLegacyKey.'_citizenship')),
            'guardian_address' => $pick($guardian['address'] ?? null, data_get($legacy, 'guardian.address'), data_get($legacy, 'guardian_address'), $sameParent['address'] ?? null, data_get($legacy, $sameParentLegacyKey.'.address'), data_get($legacy, $sameParentLegacyKey.'_address')),
            'guardian_domicile' => $pick($guardian['domicile'] ?? null, data_get($legacy, 'guardian.domicile'), data_get($legacy, 'guardian_domicile'), $sameParent['domicile'] ?? null, data_get($legacy, $sameParentLegacyKey.'.domicile'), data_get($legacy, $sameParentLegacyKey.'_domicile')),
            'guardian_phone' => $pick($applicant->guardian_phone, $applicant->parent_phone, data_get($legacy, 'parent_phone'), data_get($legacy, 'guardian_phone'), $guardianType === 'father' ? ($father['phone'] ?? data_get($legacy, 'father_phone')) : null, $guardianType === 'mother' ? ($mother['phone'] ?? data_get($legacy, 'mother_phone')) : null),
            'guardian_email' => $pick($applicant->guardian_email, $applicant->parent_email, data_get($legacy, 'parent_email'), data_get($legacy, 'guardian_email')),
            'guardian_education' => $pick($guardian['education'] ?? null, data_get($legacy, 'guardian.education'), data_get($legacy, 'guardian_education'), $sameParent['education'] ?? null, data_get($legacy, $sameParentLegacyKey.'.education'), data_get($legacy, $sameParentLegacyKey.'_education')),
            'guardian_occupation' => $pick($guardian['occupation'] ?? null, $guardian['job'] ?? null, data_get($legacy, 'guardian.occupation'), data_get($legacy, 'guardian.job'), data_get($legacy, 'guardian_job'), $sameParent['occupation'] ?? null, $sameParent['job'] ?? null, data_get($legacy, $sameParentLegacyKey.'.job'), data_get($legacy, $sameParentLegacyKey.'_job')),
            'guardian_income' => $pick($guardian['income'] ?? null, data_get($legacy, 'guardian.income'), data_get($legacy, 'guardian_income'), $sameParent['income'] ?? null, data_get($legacy, $sameParentLegacyKey.'.income'), data_get($legacy, $sameParentLegacyKey.'_income')),
            'guardian_birth_place' => $pick($guardian['birth_place'] ?? null, data_get($legacy, 'guardian_birth_place'), $sameParent['birth_place'] ?? null, data_get($legacy, $sameParentLegacyKey.'.birth_place'), data_get($legacy, $sameParentLegacyKey.'_birth_place')),
            'guardian_birth_date' => $date($guardian['birth_date'] ?? data_get($legacy, 'guardian_birth_date') ?? ($sameParent['birth_date'] ?? data_get($legacy, $sameParentLegacyKey.'_birth_date'))),
            'special_needs' => $pick($additional['special_needs'] ?? null, data_get($legacy, 'special_needs_other'), data_get($legacy, 'special_needs')),
            'health_note' => $pick($additional['health_note'] ?? null, data_get($legacy, 'health_note'), data_get($legacy, 'health_notes')),
            'allergies' => $pick($additional['allergies'] ?? null, data_get($legacy, 'allergies')),
            'support_needs' => $pick(data_get($legacy, 'support_needs')),
            'residence_status' => $pick(data_get($legacy, 'residence_status')),
            'transportation' => $pick(data_get($legacy, 'transportation')),
            'distance_category' => $pick(data_get($legacy, 'distance_category')),
            'travel_time' => $pick(data_get($legacy, 'travel_time')),
            'school_funder' => $pick(data_get($legacy, 'school_funder')),
        ];
    }

    private function render(PmbmApplicant $applicant, string $type)
    {
        abort_unless($applicant->submitted_at && $applicant->registration_number, 404);
        abort_unless($type !== 'application' || ($applicant->submitted_at && $applicant->registration_number), 404);
        $applicant->loadMissing('period.academicYear', 'documents.requirement');
        $school = SchoolProfile::query()->first();
        $code = $this->code($applicant, $type);
        $view = match ($type) {
            'receipt' => 'pmbm.pdf.receipt',
            'application' => 'pmbm.pdf.application',
            default => 'pmbm.pdf.acceptance',
        };
        $filename = match ($type) {
            'receipt' => 'Tanda-Terima-',
            'application' => 'Formulir-Pendaftaran-',
            default => 'Surat-Diterima-',
        }.$applicant->registration_number.'.pdf';
        activity('pmbm')->performedOn($applicant)->withProperties(['type' => $type])->log('Dokumen PMBM diunduh.');
        $viewData = compact('applicant', 'school', 'code');
        if ($type === 'application') {
            $viewData['formData'] = $this->applicationFormData($applicant);
        }

        return Pdf::loadView($view, $viewData)->setPaper('a4')->download($filename);
    }
}
