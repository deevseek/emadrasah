<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Api\Mobile\V1\Concerns\ApiResponse;
use App\Http\Controllers\Api\Mobile\V1\Concerns\Paginates;
use App\Http\Resources\Mobile\StudentGradeResource;
use App\Models\AcademicSubject;
use App\Models\Classroom;
use App\Models\StudentGrade;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GradeController extends Controller
{
    use ApiResponse;
    use Paginates;

    public function index(Request $request): JsonResponse
    {
        $query = StudentGrade::query()->with(['student', 'subject']);

        foreach (['student_id', 'classroom_id', 'academic_subject_id', 'semester_id'] as $field) {
            if ($request->filled($field)) {
                $query->where($field === 'academic_subject_id' ? 'academic_subject_id' : $field, (int) $request->query($field));
            }
        }

        $query->orderBy('id');

        $result = $this->paginated($query, $request, StudentGradeResource::class);

        return response()->json($this->ok($result['data'], 'Daftar nilai berhasil diambil.', $result['meta']), 200);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'classroom_id' => ['required', 'integer', 'exists:classrooms,id'],
            'semester_id' => ['required', 'integer', 'exists:semesters,id'],
            'academic_subject_id' => ['required', 'integer', 'exists:academic_subjects,id'],
            'scores' => ['required', 'array', 'min:1'],
            'scores.*.student_id' => ['required', 'integer', 'exists:students,id'],
            'scores.*.score' => ['required', 'numeric', 'min:0', 'max:100'],
            'scores.*.notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $classroom = Classroom::findOrFail($validated['classroom_id']);
        $semester = \App\Models\Semester::findOrFail($validated['semester_id']);
        $subject = AcademicSubject::findOrFail($validated['academic_subject_id']);

        $saved = 0;
        foreach ($validated['scores'] as $row) {
            $student = \App\Models\Student::findOrFail($row['student_id']);
            StudentGrade::query()->updateOrCreate(
                [
                    'academic_year_id' => $semester->academic_year_id,
                    'semester_id' => $semester->id,
                    'classroom_id' => $classroom->id,
                    'student_id' => $student->id,
                    'academic_subject_id' => $subject->id,
                ],
                [
                    'score' => $row['score'],
                    'notes' => $row['notes'] ?? null,
                    'recorded_by' => $request->user()->id,
                    'updated_by' => $request->user()->id,
                ]
            );
            $saved++;
        }

        return response()->json($this->ok(['saved' => $saved], 'Nilai berhasil disimpan.'), 201);
    }
}