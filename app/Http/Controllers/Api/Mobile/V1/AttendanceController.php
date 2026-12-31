<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Api\Mobile\V1\Concerns\ApiResponse;
use App\Http\Controllers\Api\Mobile\V1\Concerns\Paginates;
use App\Http\Resources\Mobile\StudentAttendanceResource;
use App\Models\Classroom;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\StudentRfidCard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AttendanceController extends Controller
{
    use ApiResponse;
    use Paginates;

    public function index(Request $request): JsonResponse
    {
        $query = StudentAttendance::query()->with(['student', 'classroom']);

        if ($request->filled('student_id')) {
            $query->where('student_id', (int) $request->query('student_id'));
        }
        if ($request->filled('classroom_id')) {
            $query->where('classroom_id', (int) $request->query('classroom_id'));
        }
        if ($request->filled('date_from')) {
            $query->whereDate('attendance_date', '>=', $request->query('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->whereDate('attendance_date', '<=', $request->query('date_to'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        $query->orderByDesc('attendance_date')->orderBy('id');

        $result = $this->paginated($query, $request, StudentAttendanceResource::class);

        return response()->json($this->ok($result['data'], 'Daftar absensi berhasil diambil.', $result['meta']), 200);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'classroom_id' => ['required', 'integer', 'exists:classrooms,id'],
            'attendance_date' => ['required', 'date'],
            'status' => ['required', 'in:present,sick,permitted,absent'],
            'source' => ['nullable', 'in:manual,qr,rfid,face'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $student = Student::findOrFail($validated['student_id']);
        $classroom = Classroom::findOrFail($validated['classroom_id']);
        $semester = \App\Models\Semester::query()
            ->where('academic_year_id', $classroom->academic_year_id)
            ->where('is_active', true)
            ->first();

        if ($semester === null) {
            return response()->json($this->error('Periode semester aktif belum diatur untuk tahun ajaran kelas ini.', 422, [], 'NO_ACTIVE_SEMESTER'), 422);
        }

        $existing = StudentAttendance::query()
            ->where('student_id', $student->id)
            ->whereDate('attendance_date', $validated['attendance_date'])
            ->first();

        $data = [
            'academic_year_id' => $classroom->academic_year_id,
            'semester_id' => $semester->id,
            'classroom_id' => $classroom->id,
            'student_id' => $student->id,
            'attendance_date' => $validated['attendance_date'],
            'status' => $validated['status'],
            'source' => $validated['source'] ?? 'manual',
            'notes' => $validated['notes'] ?? null,
            'recorded_by' => $request->user()->id,
        ];

        [$attendance, $created] = $this->saveAttendance($existing, $data);

        return response()->json($this->ok([
            'attendance' => new StudentAttendanceResource($attendance->load(['student', 'classroom'])),
            'created' => $created,
        ], $created ? 'Absensi berhasil dicatat.' : 'Data absensi telah diperbarui.'), $created ? 201 : 200);
    }

    public function scan(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'rfid_uid' => ['required', 'string', 'max:100'],
            'classroom_id' => ['nullable', 'integer', 'exists:classrooms,id'],
            'attendance_date' => ['nullable', 'date'],
            'status' => ['nullable', 'in:present,sick,permitted,absent'],
        ]);

        $card = StudentRfidCard::query()
            ->with('student')
            ->where('uid', \App\Models\StudentRfidCard::normalizeUid($validated['rfid_uid']))
            ->where('is_active', true)
            ->first();

        if ($card === null) {
            return response()->json($this->error('Kartu RFID tidak dikenali atau sudah nonaktif.', 422, ['rfid_uid' => ['Kartu RFID tidak dikenali.']], 'RFID_CARD_NOT_FOUND'), 422);
        }

        $student = $card->student;
        $classroomId = $validated['classroom_id'] ?? $student->activeClassroomMembership?->classroom_id;
        $classroom = $classroomId ? Classroom::find($classroomId) : null;

        if ($classroom === null) {
            return response()->json($this->error('Siswa belum memiliki rombel aktif untuk absensi.', 422, ['classroom_id' => ['Belum ada rombel aktif.']], 'NO_CLASSROOM'), 422);
        }

        $date = $validated['attendance_date'] ?? now('Asia/Jakarta')->toDateString();
        $semester = \App\Models\Semester::query()
            ->where('academic_year_id', $classroom->academic_year_id)
            ->where('is_active', true)
            ->first();

        if ($semester === null) {
            return response()->json($this->error('Periode semester aktif belum diatur untuk tahun ajaran kelas ini.', 422, [], 'NO_ACTIVE_SEMESTER'), 422);
        }

        $existing = StudentAttendance::query()
            ->where('student_id', $student->id)
            ->whereDate('attendance_date', $date)
            ->first();

        $data = [
            'academic_year_id' => $classroom->academic_year_id,
            'semester_id' => $semester->id,
            'classroom_id' => $classroom->id,
            'student_id' => $student->id,
            'attendance_date' => $date,
            'status' => $validated['status'] ?? 'present',
            'source' => 'rfid',
            'scanned_at' => now(),
            'recorded_by' => $request->user()->id,
        ];

        [$attendance, $created] = $this->saveAttendance($existing, $data);

        return response()->json($this->ok([
            'attendance' => new StudentAttendanceResource($attendance->load(['student', 'classroom'])),
            'student_name' => $student->full_name,
            'created' => $created,
        ], $created ? 'Absensi RFID berhasil dicatat.' : 'Absensi RFID telah diperbarui.'), $created ? 201 : 200);
    }
    /**
     * @param  array<string, mixed>  $data
     * @return array{0: StudentAttendance, 1: bool}
     */
    private function saveAttendance(?StudentAttendance $existing, array $data): array
    {
        if ($existing === null) {
            return [StudentAttendance::create($data), true];
        }

        $existing->update($data);

        return [$existing, false];
    }

}