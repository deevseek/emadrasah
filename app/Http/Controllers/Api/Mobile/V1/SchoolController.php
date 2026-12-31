<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\SchoolProfile;
use App\Models\Semester;
use App\Http\Controllers\Api\Mobile\V1\Concerns\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SchoolController extends Controller
{
    use ApiResponse;

    public function profile(Request $request): JsonResponse
    {
        $profile = SchoolProfile::query()->first();

        $data = $profile === null ? [] : [
            'id' => $profile->id,
            'name' => $profile->name,
            'npsn' => $profile->npsn,
            'address' => $profile->address,
            'phone' => $profile->phone,
            'email' => $profile->email,
            'logo_url' => $profile->logo_path ? asset('storage/'.$profile->logo_path) : null,
            'leader_name' => $profile->leader_name ?? null,
            'leader_position' => $profile->leader_position ?? null,
        ];

        return response()->json($this->ok($data, 'Profil madrasah berhasil diambil.'));
    }

    public function academicYears(): JsonResponse
    {
        $years = AcademicYear::query()
            ->orderByDesc('id')
            ->get(['id', 'name', 'is_active', 'start_date', 'end_date']);

        return response()->json($this->ok([
            'items' => $years->map(fn (AcademicYear $year): array => [
                'id' => $year->id,
                'name' => $year->name,
                'is_active' => (bool) $year->is_active,
                'start_date' => $year->start_date?->toDateString(),
                'end_date' => $year->end_date?->toDateString(),
            ])->all(),
        ], 'Daftar tahun ajaran berhasil diambil.'));
    }

    public function semesters(AcademicYear $academicYear): JsonResponse
    {
        $items = Semester::query()
            ->where('academic_year_id', $academicYear->id)
            ->orderBy('id')
            ->get(['id', 'name', 'is_active', 'start_date', 'end_date']);

        return response()->json($this->ok([
            'items' => $items->map(fn (Semester $semester): array => [
                'id' => $semester->id,
                'name' => $semester->name,
                'is_active' => (bool) $semester->is_active,
                'start_date' => $semester->start_date?->toDateString(),
                'end_date' => $semester->end_date?->toDateString(),
            ])->all(),
        ], 'Daftar semester berhasil diambil.'));
    }

    public function activePeriod(): JsonResponse
    {
        $year = AcademicYear::query()->where('is_active', true)->first();
        $semester = $year === null ? null : Semester::query()->where('academic_year_id', $year->id)->where('is_active', true)->first();

        return response()->json($this->ok([
            'academic_year' => $year === null ? null : [
                'id' => $year->id,
                'name' => $year->name,
            ],
            'semester' => $semester === null ? null : [
                'id' => $semester->id,
                'name' => $semester->name,
            ],
        ], 'Periode akademik aktif berhasil diambil.'));
    }
}