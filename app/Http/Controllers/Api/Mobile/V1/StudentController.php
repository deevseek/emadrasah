<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Api\Mobile\V1\Concerns\ApiResponse;
use App\Http\Controllers\Api\Mobile\V1\Concerns\Paginates;
use App\Http\Resources\Mobile\StudentResource;
use App\Models\Classroom;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StudentController extends Controller
{
    use ApiResponse;
    use Paginates;

    public function index(Request $request): JsonResponse
    {
        $query = Student::query();

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(function ($inner) use ($search) {
                $inner->where('full_name', 'like', "%{$search}%")
                    ->orWhere('nisn', 'like', "%{$search}%")
                    ->orWhere('nik', 'like', "%{$search}%");
            });
        }

        if ($request->filled('classroom_id')) {
            $query->whereHas('classroomMemberships', fn ($membership) => $membership
                ->where('classroom_id', (int) $request->query('classroom_id'))
                ->where('status', 'active'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        if ($request->filled('academic_year_id')) {
            $query->whereHas('classroomMemberships.classroom.academicYear', fn ($year) => $year
                ->where('id', (int) $request->query('academic_year_id')));
        }

        $sort = in_array($request->query('sort'), ['full_name', 'nisn', 'created_at'], true)
            ? $request->query('sort')
            : 'full_name';
        $direction = $request->query('direction') === 'desc' ? 'desc' : 'asc';

        $query->orderBy($sort, $direction)->orderBy('id');

        $result = $this->paginated($query, $request, StudentResource::class);

        return response()->json($this->ok($result['data'], 'Daftar siswa berhasil diambil.', $result['meta']), 200);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $student = Student::query()
            ->with(['activeClassroomMembership.classroom.academicYear', 'guardians'])
            ->findOrFail($id);

        $invoices = \App\Models\Finance\StudentInvoice::query()
            ->where('student_id', $student->id)
            ->where('outstanding_amount', '>', 0)
            ->count();

        return response()->json($this->ok([
            'student' => new StudentResource($student),
            'active_classroom' => $student->activeClassroomMembership?->classroom ? [
                'id' => $student->activeClassroomMembership->classroom->id,
                'display_name' => $student->activeClassroomMembership->classroom->display_name,
                'academic_year' => $student->activeClassroomMembership->classroom->academicYear?->name,
            ] : null,
            'guardians' => $student->guardians->map(fn ($guardian): array => [
                'id' => $guardian->id,
                'name' => $guardian->full_name ?? $guardian->user?->name,
                'relationship' => $student->guardians->firstWhere('id', $guardian->id)?->pivot?->relationship,
            ])->values(),
            'unpaid_invoice_count' => $invoices,
        ], 'Data siswa berhasil diambil.'));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:200'],
            'nisn' => ['nullable', 'string', 'max:30', Rule::unique('students', 'nisn')],
            'nik' => ['nullable', 'string', 'max:30'],
            'gender' => ['required', 'in:male,female'],
            'birth_place' => ['nullable', 'string', 'max:150'],
            'birth_date' => ['nullable', 'date'],
            'address' => ['nullable', 'string'],
            'guardian_name' => ['nullable', 'string', 'max:200'],
            'status' => ['nullable', 'in:active,inactive,graduated,dropped'],
        ]);

        $student = Student::query()->create($validated + ['created_by' => $request->user()->id]);

        return response()->json($this->ok(new StudentResource($student), 'Siswa berhasil ditambahkan.'), 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $student = Student::findOrFail($id);

        $validated = $request->validate([
            'full_name' => ['sometimes', 'required', 'string', 'max:200'],
            'nisn' => ['nullable', 'string', 'max:30', Rule::unique('students', 'nisn')->ignore($student->id)],
            'nik' => ['nullable', 'string', 'max:30'],
            'gender' => ['sometimes', 'required', 'in:male,female'],
            'birth_place' => ['nullable', 'string', 'max:150'],
            'birth_date' => ['nullable', 'date'],
            'address' => ['nullable', 'string'],
            'guardian_name' => ['nullable', 'string', 'max:200'],
            'status' => ['nullable', 'in:active,inactive,graduated,dropped'],
        ]);

        $student->update($validated);

        return response()->json($this->ok(new StudentResource($student), 'Data siswa berhasil diperbarui.'));
    }

    public function changeStatus(Request $request, string $id): JsonResponse
    {
        $student = Student::findOrFail($id);

        $validated = $request->validate([
            'status' => ['required', 'in:active,inactive,graduated,dropped'],
        ]);

        $student->update(['status' => $validated['status']]);

        return response()->json($this->ok(new StudentResource($student), 'Status siswa berhasil diperbarui.'));
    }
}