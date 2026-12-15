<?php

declare(strict_types=1);

namespace App\Services\Pmbm;

use App\Enums\PmbmStatus;
use App\Models\GuardianProfile;
use App\Models\PmbmApplicant;
use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\User;
use App\Services\Finance\PmbmFinanceSyncService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EnrollmentService
{
    public function convert(PmbmApplicant $applicant, User $actor): Student
    {
        abort_unless($actor->can('pmbm.enrollment.convert'), 403);
        return DB::transaction(function () use ($applicant, $actor): Student {
            $applicant = PmbmApplicant::query()->lockForUpdate()->with('period.academicYear')->findOrFail($applicant->id);
            if ($applicant->student_id) return $applicant->student;
            if ($applicant->status !== PmbmStatus::Accepted || $applicant->payment_status !== 'paid') {
                throw ValidationException::withMessages(['enrollment' => 'Konversi memerlukan keputusan diterima dan seluruh biaya PMBM lunas.']);
            }
            if (! $applicant->period->academicYear) throw ValidationException::withMessages(['period' => 'Tahun ajaran tidak tersedia.']);
            foreach (['nik', 'nisn'] as $field) {
                if ($applicant->$field && Student::query()->where($field, $applicant->$field)->exists()) {
                    throw ValidationException::withMessages([$field => 'Identitas sudah terdaftar sebagai siswa. Periksa data sebelum konversi.']);
                }
            }
            $student = Student::query()->create([
                'full_name' => $applicant->full_name,
                'nik' => $applicant->nik,
                'nisn' => $applicant->nisn,
                'gender' => $applicant->gender,
                'birth_place' => $applicant->birth_place,
                'birth_date' => $applicant->birth_date,
                'address' => $applicant->address_data['address'] ?? null,
                'phone' => $applicant->guardian_phone,
                'father_name' => $applicant->father_data['name'] ?? null,
                'mother_name' => $applicant->mother_data['name'] ?? null,
                'guardian_name' => $applicant->guardian_name,
                'special_needs' => $applicant->additional_data['special_needs'] ?? null,
                'status' => 'active',
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);
            if ($applicant->guardian_email) {
                $guardian = GuardianProfile::query()->whereHas('user', fn ($q) => $q->where('email', $applicant->guardian_email))->first();
                if ($guardian) StudentGuardian::query()->firstOrCreate(['guardian_id' => $guardian->id, 'student_id' => $student->id], ['relationship' => $guardian->relationship ?: 'guardian', 'is_primary' => true, 'can_view_academic' => true, 'can_view_finance' => true, 'can_request_leave' => true]);
            }
            $applicant->update(['student_id' => $student->id, 'enrolled_at' => now(), 'enrolled_by' => $actor->id]);
            app(PmbmFinanceSyncService::class)->linkApplicantPaymentsToStudent($applicant->id, $student->id);
            app(WorkflowService::class)->transition($applicant, PmbmStatus::Enrolled, $actor);
            activity('pmbm')->causedBy($actor)->performedOn($applicant)->withProperties(['student_id' => $student->id])->log('Pendaftar dikonversi menjadi siswa.');
            return $student;
        });
    }
}