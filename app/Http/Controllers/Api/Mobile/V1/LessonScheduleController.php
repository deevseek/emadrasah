<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Api\Mobile\V1\Concerns\ApiResponse;
use App\Http\Controllers\Api\Mobile\V1\Concerns\Paginates;
use App\Http\Requests\Academic\LessonScheduleRequest;
use App\Http\Resources\Mobile\LessonScheduleResource;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\LessonSchedule;
use App\Models\Semester;
use App\Models\User;
use App\Services\Academic\LessonScheduleService;
use App\Services\Academic\TeachingJournalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LessonScheduleController extends Controller
{
    use ApiResponse;
    use Paginates;

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $viewAll = $user->can('teaching-journals.view-all');
        $personnel = app(TeachingJournalService::class)->activePersonnel($user);

        $query = LessonSchedule::query()
            ->with(['academicYear', 'semester', 'classroom.gradeLevel', 'subject', 'personnel']);

        if (! $viewAll) {
            if ($personnel === null) {
                return response()->json($this->error('Akun Anda belum terhubung dengan Data Personalia.', 403, [], 'NO_PERSONNEL'), 403);
            }
            $query->where('personnel_id', $personnel->id);
        }
        if ($request->filled('personnel_id') && (! $viewAll && (int) $request->query('personnel_id') !== (int) $personnel->id)) {
            return response()->json($this->error('Anda hanya dapat melihat jadwal guru yang Anda ajari.', 403, [], 'FORBIDDEN'), 403);
        }

        foreach ([
            'classroom_id' => 'classroom_id',
            'academic_subject_id' => 'academic_subject_id',
            'day_of_week' => 'day_of_week',
            'academic_year_id' => 'academic_year_id',
            'semester_id' => 'semester_id',
        ] as $field => $column) {
            if ($request->filled($field)) {
                $query->where($column, (int) $request->query($field));
            }
        }
        if ($request->filled('active')) {
            $query->where('active', $request->boolean('active'));
        }

        $query->orderBy('academic_year_id')->orderBy('semester_id')->orderBy('day_of_week')->orderBy('start_time');

        $result = $this->paginated($query, $request, LessonScheduleResource::class);

        return response()->json($this->ok($result['data'], 'Daftar jadwal pelajaran berhasil diambil.', $result['meta']), 200);
    }

    public function today(Request $request, LessonScheduleService $service): JsonResponse
    {
        $validated = $request->validate([
            'classroom_id' => ['required', 'integer', 'exists:classrooms,id'],
        ]);
        $user = $request->user();
        $viewAll = $user->can('teaching-journals.view-all');
        $personnel = app(TeachingJournalService::class)->activePersonnel($user);

        $classroom = Classroom::findOrFail($validated['classroom_id']);
        $semester = Semester::query()
            ->where('academic_year_id', $classroom->academic_year_id)
            ->where('is_active', true)
            ->first();

        if ($semester === null) {
            return response()->json($this->error('Semester aktif belum diatur untuk tahun ajaran kelas ini.', 422, [], 'NO_ACTIVE_SEMESTER'), 422);
        }

        if (! $viewAll) {
            if ($personnel === null) {
                return response()->json($this->error('Akun Anda belum terhubung dengan Data Personalia.', 403, [], 'NO_PERSONNEL'), 403);
            }
            $owned = LessonSchedule::query()
                ->where('classroom_id', $classroom->id)
                ->where('semester_id', $semester->id)
                ->where('personnel_id', $personnel->id)
                ->exists();

            if (! $owned) {
                return response()->json($this->error('Anda hanya dapat melihat jadwal rombel yang Anda ajari.', 403, [], 'FORBIDDEN'), 403);
            }
        }

        $data = $service->currentAndNext($classroom->id, $semester->id);
        $time = now('Asia/Jakarta')->format('H:i:s');
        $timeline = $data['timeline'];
        if (! $viewAll) {
            $timeline = $timeline->where('personnel_id', $personnel->id)->values();
        }
        $current = $viewAll ? $data['current'] : $timeline->first(fn (LessonSchedule $schedule) => $schedule->start_time <= $time && $schedule->end_time > $time);
        $next = $viewAll ? $data['next'] : $timeline->first(fn (LessonSchedule $schedule) => $schedule->start_time > $time);

        return response()->json($this->ok([
            'classroom_id' => $classroom->id,
            'classroom_name' => $classroom->display_name,
            'semester_id' => $semester->id,
            'date' => now('Asia/Jakarta')->toDateString(),
            'current' => $current ? new LessonScheduleResource($current) : null,
            'next' => $next ? new LessonScheduleResource($next) : null,
            'timeline' => $timeline->map(fn (LessonSchedule $schedule): LessonScheduleResource => new LessonScheduleResource($schedule))->all(),
        ], 'Jadwal hari ini dan berikutnya berhasil diambil.'), 200);
    }

    public function store(LessonScheduleRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $validated['start_time'] .= ':00';
        $validated['end_time'] .= ':00';

        $schedule = DB::transaction(function () use ($validated, $request): LessonSchedule {
            Classroom::whereKey($validated['classroom_id'])->lockForUpdate()->firstOrFail();
            app(LessonScheduleService::class)->ensureNoConflict($validated);
            $schedule = LessonSchedule::create($validated + [
                'active' => true,
                'created_by' => $request->user()->id,
            ]);

            return $schedule;
        });

        return response()->json($this->ok(new LessonScheduleResource($schedule->load(['academicYear', 'semester', 'classroom.gradeLevel', 'subject', 'personnel'])), 'Jadwal pelajaran berhasil ditambahkan.'), 201);
    }

    public function deactivate(Request $request, string $lessonSchedule): JsonResponse
    {
        $this->ensureManageSchedule($request->user());
        $schedule = LessonSchedule::findOrFail($lessonSchedule);
        $schedule->update(['active' => false]);

        return response()->json($this->ok(new LessonScheduleResource($schedule->fresh(['academicYear', 'semester', 'classroom.gradeLevel', 'subject', 'personnel'])), 'Penugasan jadwal berhasil nonaktifkan.'), 200);
    }

    private function ensureManageSchedule(User $user): void
    {
        if (! $user->can('lesson-schedules.manage') || ! $user->can('teaching-journals.manage') || ! $user->can('teaching-journals.view-all')) {
            abort(403, 'Anda tidak memiliki izin mengelola jadwal pelajaran.');
        }
    }
}