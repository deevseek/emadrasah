<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Api\Mobile\V1\Concerns\ApiResponse;
use App\Http\Controllers\Api\Mobile\V1\Concerns\Paginates;
use App\Http\Resources\Mobile\ClassroomResource;
use App\Models\Classroom;
use App\Models\ClassroomMembership;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClassroomController extends Controller
{
    use ApiResponse;
    use Paginates;

    public function index(Request $request): JsonResponse
    {
        $query = Classroom::query()->with(['gradeLevel', 'academicYear', 'homeroomPersonnel'])
            ->withCount(['activeMemberships as student_count']);

        if ($request->filled('academic_year_id')) {
            $query->where('academic_year_id', (int) $request->query('academic_year_id'));
        }
        if ($request->filled('grade_level_id')) {
            $query->where('grade_level_id', (int) $request->query('grade_level_id'));
        }
        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(fn ($inner) => $inner
                ->where('code', 'like', "%{$search}%")
                ->orWhere('name', 'like', "%{$search}%"));
        }

        $query->orderBy('grade_level_id')->orderBy('code');

        $result = $this->paginated($query, $request, ClassroomResource::class);

        return response()->json($this->ok($result['data'], 'Daftar kelas berhasil diambil.', $result['meta']), 200);
    }

    public function show(string $id): JsonResponse
    {
        $classroom = Classroom::query()
            ->with(['gradeLevel', 'academicYear', 'homeroomPersonnel', 'memberships.student.guardians'])
            ->findOrFail($id);

        return response()->json($this->ok([
            'classroom' => new ClassroomResource($classroom),
            'members' => $classroom->memberships->map(fn ($membership): array => [
                'student_id' => $membership->student_id,
                'full_name' => $membership->student?->full_name,
                'status' => $membership->status,
                'joined_at' => $membership->joined_at?->toDateString(),
            ])->values(),
        ], 'Data kelas berhasil diambil.'));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'academic_year_id' => ['required', 'integer', 'exists:academic_years,id'],
            'grade_level_id' => ['required', 'integer', 'exists:grade_levels,id'],
            'code' => ['required', 'string', 'max:50'],
            'name' => ['nullable', 'string', 'max:150'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:500'],
            'homeroom_personnel_id' => ['nullable', 'integer', 'exists:personnel,id'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $classroom = Classroom::query()->create($validated + ['created_by' => $request->user()->id]);

        return response()->json($this->ok(new ClassroomResource($classroom->load(['gradeLevel', 'academicYear', 'homeroomPersonnel'])), 'Kelas berhasil ditambahkan.'), 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $classroom = Classroom::findOrFail($id);

        $validated = $request->validate([
            'academic_year_id' => ['sometimes', 'required', 'integer', 'exists:academic_years,id'],
            'grade_level_id' => ['sometimes', 'required', 'integer', 'exists:grade_levels,id'],
            'code' => ['sometimes', 'required', 'string', 'max:50'],
            'name' => ['nullable', 'string', 'max:150'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:500'],
            'homeroom_personnel_id' => ['nullable', 'integer', 'exists:personnel,id'],
            'is_active' => ['sometimes', 'required', 'boolean'],
        ]);

        $classroom->update($validated);

        return response()->json($this->ok(new ClassroomResource($classroom->fresh(['gradeLevel', 'academicYear', 'homeroomPersonnel'])), 'Data kelas berhasil diperbarui.'));
    }

    public function syncMember(Request $request, string $id): JsonResponse
    {
        $classroom = Classroom::findOrFail($id);

        $validated = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'status' => ['required', 'in:active,left'],
        ]);

        $student = Student::findOrFail($validated['student_id']);

        $membership = ClassroomMembership::query()
            ->where('classroom_id', $classroom->id)
            ->where('student_id', $student->id)
            ->first();

        if ($membership === null) {
            $membership = ClassroomMembership::create([
                'classroom_id' => $classroom->id,
                'student_id' => $student->id,
                'academic_year_id' => $classroom->academic_year_id,
                'status' => $validated['status'],
                'joined_at' => now(),
                'updated_by' => $request->user()->id,
            ]);
        } else {
            $membership->update([
                'academic_year_id' => $classroom->academic_year_id,
                'status' => $validated['status'],
                'updated_by' => $request->user()->id,
            ]);
        }

        return response()->json($this->ok([
            'classroom_id' => $classroom->id,
            'student_id' => $student->id,
            'status' => $membership->status,
        ], 'Anggota kelas berhasil diperbarui.'));
    }

    public function destroyMember(Request $request, string $id, string $studentId): JsonResponse
    {
        $classroom = Classroom::findOrFail($id);

        $membership = ClassroomMembership::query()
            ->where('classroom_id', $classroom->id)
            ->where('student_id', $studentId)
            ->firstOrFail();

        $membership->delete();

        return response()->json($this->ok(null, 'Anggota kelas telah dihapus dari rombongan belajar.'));
    }
}