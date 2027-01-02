<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Api\Mobile\V1\Concerns\ApiResponse;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Semester;
use App\Models\StudentAttendance;
use App\Models\StudentGrade;
use App\Models\TeachingJournal;
use App\Models\TeachingJournalTemplate;
use App\Services\Academic\StudentAttendanceXlsxService;
use App\Services\Academic\TeachingJournalReportService;
use App\Services\Academic\TeachingJournalService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AcademicReportController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $filters = $this->filters($request);
        $allowed = $this->allowedClassroomIds($request->user(), $filters['academic_year_id'], $filters['semester_id']);
        if ($filters['classroom_id'] !== null) {
            $this->ensureClassroomAccess($request->user(), $filters['classroom_id']);
        }

        $attendanceQuery = StudentAttendance::query()
            ->where('academic_year_id', $filters['academic_year_id'])
            ->where('semester_id', $filters['semester_id'])
            ->when($filters['classroom_id'], fn ($query, int $classroom) => $query->where('classroom_id', $classroom))
            ->when($filters['from_date'], fn ($query, string $date) => $query->whereDate('attendance_date', '>=', $date))
            ->when($filters['to_date'], fn ($query, string $date) => $query->whereDate('attendance_date', '<=', $date));
        $gradeQuery = StudentGrade::query()
            ->where('academic_year_id', $filters['academic_year_id'])
            ->where('semester_id', $filters['semester_id'])
            ->when($filters['classroom_id'], fn ($query, int $classroom) => $query->where('classroom_id', $classroom));
        $journalQuery = TeachingJournal::query()
            ->where('academic_year_id', $filters['academic_year_id'])
            ->where('semester_id', $filters['semester_id'])
            ->when($filters['classroom_id'], fn ($query, int $classroom) => $query->where('classroom_id', $classroom))
            ->when($filters['from_date'], fn ($query, string $date) => $query->whereDate('journal_date', '>=', $date))
            ->when($filters['to_date'], fn ($query, string $date) => $query->whereDate('journal_date', '<=', $date));

        if ($allowed !== null) {
            $attendanceQuery->whereIn('classroom_id', $allowed);
            $gradeQuery->whereIn('classroom_id', $allowed);
            $journalQuery->whereIn('classroom_id', $allowed);
        }

        $attendanceByClass = DB::table('student_attendances')
            ->select('classroom_id')
            ->selectRaw('count(*) as total')
            ->selectRaw("sum(status = 'present') as present")
            ->selectRaw("sum(status = 'sick') as sick")
            ->selectRaw("sum(status = 'permitted') as permitted")
            ->selectRaw("sum(status = 'absent') as absent")
            ->where('academic_year_id', $filters['academic_year_id'])
            ->where('semester_id', $filters['semester_id'])
            ->when($filters['classroom_id'], fn ($query, int $classroom) => $query->where('classroom_id', $classroom))
            ->when($filters['from_date'], fn ($query, string $date) => $query->where('attendance_date', '>=', $date))
            ->when($filters['to_date'], fn ($query, string $date) => $query->where('attendance_date', '<=', $date))
            ->when($allowed !== null, fn ($query) => $query->whereIn('classroom_id', $allowed))
            ->groupBy('classroom_id')
            ->get()
            ->keyBy('classroom_id');

        $gradeByClass = DB::table('student_grades')
            ->select('classroom_id')
            ->selectRaw('count(*) as total')
            ->selectRaw('avg(score) as average_score')
            ->selectRaw("sum(score >= 90) as a")
            ->selectRaw("sum(score >= 80 and score < 90) as b")
            ->selectRaw("sum(score >= 70 and score < 80) as c")
            ->selectRaw("sum(score < 70) as d")
            ->where('academic_year_id', $filters['academic_year_id'])
            ->where('semester_id', $filters['semester_id'])
            ->when($filters['classroom_id'], fn ($query, int $classroom) => $query->where('classroom_id', $classroom))
            ->when($allowed !== null, fn ($query) => $query->whereIn('classroom_id', $allowed))
            ->groupBy('classroom_id')
            ->get()
            ->keyBy('classroom_id');

        $journalByClass = DB::table('teaching_journals')
            ->select('classroom_id')
            ->selectRaw('count(*) as total')
            ->selectRaw('count(distinct personnel_id) as teachers')
            ->selectRaw('count(distinct academic_subject_id) as subjects')
            ->selectRaw('max(journal_date) as last_meeting')
            ->where('academic_year_id', $filters['academic_year_id'])
            ->where('semester_id', $filters['semester_id'])
            ->when($filters['classroom_id'], fn ($query, int $classroom) => $query->where('classroom_id', $classroom))
            ->when($filters['from_date'], fn ($query, string $date) => $query->where('journal_date', '>=', $date))
            ->when($filters['to_date'], fn ($query, string $date) => $query->where('journal_date', '<=', $date))
            ->when($allowed !== null, fn ($query) => $query->whereIn('classroom_id', $allowed))
            ->groupBy('classroom_id')
            ->get()
            ->keyBy('classroom_id');

        $teacherRows = DB::table('teaching_journals')
            ->select('personnel_id')
            ->selectRaw('count(*) as journals')
            ->selectRaw('count(distinct classroom_id) as classrooms')
            ->selectRaw('count(distinct academic_subject_id) as subjects')
            ->selectRaw('max(journal_date) as last_meeting')
            ->where('academic_year_id', $filters['academic_year_id'])
            ->where('semester_id', $filters['semester_id'])
            ->when($filters['classroom_id'], fn ($query, int $classroom) => $query->where('classroom_id', $classroom))
            ->when($filters['from_date'], fn ($query, string $date) => $query->where('journal_date', '>=', $date))
            ->when($filters['to_date'], fn ($query, string $date) => $query->where('journal_date', '<=', $date))
            ->when($allowed !== null, fn ($query) => $query->whereIn('classroom_id', $allowed))
            ->groupBy('personnel_id')
            ->get();

        $teacherNames = \App\Models\Personnel::query()
            ->whereIn('id', $teacherRows->pluck('personnel_id'))
            ->get()
            ->keyBy('id');

        $classroomIds = $filters['classroom_id'] !== null
            ? [$filters['classroom_id']]
            : ($allowed ?? Classroom::query()->where('academic_year_id', $filters['academic_year_id'])->where('is_active', true)->pluck('id')->all());

        $classes = Classroom::query()
            ->with('gradeLevel')
            ->whereIn('id', $classroomIds)
            ->orderBy('grade_level_id')
            ->orderBy('code')
            ->get()
            ->map(fn (Classroom $classroom): array => [
                'classroom_id' => $classroom->id,
                'classroom_name' => $classroom->display_name,
                'grade_level' => $classroom->gradeLevel?->name,
                'attendance' => $this->attendanceSummary($attendanceByClass->get((int) $classroom->id)),
                'grades' => $this->gradeSummary($gradeByClass->get((int) $classroom->id)),
                'journals' => [
                    'total' => (int) ($journalByClass->get((int) $classroom->id)?->total ?? 0),
                    'teachers' => (int) ($journalByClass->get((int) $classroom->id)?->teachers ?? 0),
                    'subjects' => (int) ($journalByClass->get((int) $classroom->id)?->subjects ?? 0),
                    'last_meeting' => $journalByClass->get((int) $classroom->id)?->last_meeting,
                ],
            ]);

        $teachers = $teacherRows->map(fn ($row): array => [
            'personnel_id' => (int) $row->personnel_id,
            'teacher_name' => $teacherNames->get((int) $row->personnel_id)?->full_name ?? '—',
            'journals' => (int) $row->journals,
            'classrooms' => (int) $row->classrooms,
            'subjects' => (int) $row->subjects,
            'last_meeting' => $row->last_meeting,
        ])->sortByDesc('journals')->values();

        $attendanceTotals = $attendanceByClass->reduce(fn (array $carry, $row): array => [
            'total' => $carry['total'] + (int) $row->total,
            'present' => $carry['present'] + (int) $row->present,
            'sick' => $carry['sick'] + (int) $row->sick,
            'permitted' => $carry['permitted'] + (int) $row->permitted,
            'absent' => $carry['absent'] + (int) $row->absent,
        ], ['total' => 0, 'present' => 0, 'sick' => 0, 'permitted' => 0, 'absent' => 0]);

        $gradeTotals = $gradeByClass->reduce(fn (array $carry, $row): array => [
            'total' => $carry['total'] + (int) $row->total,
            'a' => $carry['a'] + (int) $row->a,
            'b' => $carry['b'] + (int) $row->b,
            'c' => $carry['c'] + (int) $row->c,
            'd' => $carry['d'] + (int) $row->d,
        ], ['total' => 0, 'a' => 0, 'b' => 0, 'c' => 0, 'd' => 0]);

        $overallAverage = (float) DB::table('student_grades')
            ->where('academic_year_id', $filters['academic_year_id'])
            ->where('semester_id', $filters['semester_id'])
            ->when($filters['classroom_id'], fn ($query, int $classroom) => $query->where('classroom_id', $classroom))
            ->when($allowed !== null, fn ($query) => $query->whereIn('classroom_id', $allowed))
            ->avg('score');

        $classCount = $classes->count();

        return response()->json($this->ok([
            'period' => [
                'academic_year_id' => $filters['academic_year_id'],
                'semester_id' => $filters['semester_id'],
                'from_date' => $filters['from_date'],
                'to_date' => $filters['to_date'],
            ],
            'summary' => [
                'classes' => $classCount,
                'attendance_records' => $attendanceTotals['total'],
                'attendance' => $attendanceTotals,
                'grade_records' => $gradeTotals['total'],
                'grades' => ['a' => $gradeTotals['a'], 'b' => $gradeTotals['b'], 'c' => $gradeTotals['c'], 'd' => $gradeTotals['d']],
                'average_score' => round($overallAverage, 2),
                'journals' => (int) $journalByClass->sum('total'),
            ],
            'classes' => $classes,
            'teachers' => $teachers->all(),
        ], 'Rekap akademik berhasil diambil.'), 200);
    }

    public function exportCsv(Request $request)
    {
        $data = $this->payload($request);
        $rows = $data['classes'];
        $headers = ['classroom_id', 'classroom_name', 'grade_level', 'attendance_total', 'present', 'sick', 'permitted', 'absent', 'grade_records', 'average_score', 'predicate_a', 'predicate_b', 'predicate_c', 'predicate_d', 'journals', 'journal_teachers', 'journal_subjects'];

        $stream = fopen('php://temp', 'r+');
        fputcsv($stream, $headers);
        foreach ($rows as $row) {
            fputcsv($stream, [
                $row['classroom_id'],
                $row['classroom_name'],
                $row['grade_level'],
                $row['attendance']['total'],
                $row['attendance']['present'],
                $row['attendance']['sick'],
                $row['attendance']['permitted'],
                $row['attendance']['absent'],
                $row['grades']['total'],
                $row['grades']['average_score'],
                $row['grades']['a'],
                $row['grades']['b'],
                $row['grades']['c'],
                $row['grades']['d'],
                $row['journals']['total'],
                $row['journals']['teachers'],
                $row['journals']['subjects'],
            ]);
        }
        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="laporan-akademik-'.now()->format('Ymd-His').'.csv"',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function exportAttendanceXlsx(Request $request, StudentAttendanceXlsxService $service): mixed
    {
        $validated = $request->validate([
            'classroom_id' => ['required', 'integer', 'exists:classrooms,id'],
            'month' => ['required', 'date_format:Y-m'],
        ]);
        $this->ensureClassroomAccess($request->user(), (int) $validated['classroom_id']);
        $month = \Carbon\CarbonImmutable::createFromFormat('!Y-m', $validated['month']);
        $classroom = Classroom::findOrFail((int) $validated['classroom_id']);
        $path = $service->export($classroom, $month, $request->user());

        return response()->download($path, $service->filename($classroom, $month), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend();
    }

    public function exportJournals(Request $request, string $format, TeachingJournalReportService $reports): mixed
    {
        $validated = $request->validate([
            'academic_year_id' => ['nullable', 'integer', 'exists:academic_years,id'],
            'semester_id' => ['nullable', 'integer', 'exists:semesters,id'],
            'classroom_id' => ['nullable', 'integer', 'exists:classrooms,id'],
            'journal_date' => ['nullable', 'date_format:Y-m-d'],
            'journal_month' => ['nullable', 'date_format:Y-m'],
            'period' => ['nullable', 'in:daily,monthly'],
        ]);

        $format = $format === 'pdf' || $format === 'docx' ? $format : 'pdf';
        $yearId = $validated['academic_year_id'] ?? (int) AcademicYear::where('is_active', true)->value('id');
        $semesterId = $validated['semester_id'] ?? (int) Semester::where('academic_year_id', $yearId)->where('is_active', true)->value('id');
        if ($semesterId <= 0) {
            throw ValidationException::withMessages(['semester_id' => 'Semester aktif untuk tahun ajaran ini belum diatur.']);
        }

        $query = TeachingJournal::query()
            ->with(['academicYear', 'semester', 'classroom.gradeLevel', 'subject', 'personnel', 'attendances'])
            ->where('academic_year_id', $yearId)
            ->where('semester_id', $semesterId);

        if (($validated['classroom_id'] ?? null) !== null) {
            $this->ensureClassroomAccess($request->user(), (int) $validated['classroom_id']);
            $query->where('classroom_id', (int) $validated['classroom_id']);
        }
        if (! $request->user()->can('teaching-journals.view-all')) {
            $personnel = app(TeachingJournalService::class)->activePersonnel($request->user());
            if ($personnel === null) {
                throw ValidationException::withMessages(['personnel_id' => 'Akun Anda belum terhubung dengan Data Personalia.']);
            }
            $query->where('personnel_id', $personnel->id);
        }

        if (($validated['period'] ?? null) === 'monthly' && ($validated['journal_month'] ?? null) !== null) {
            $start = \Carbon\CarbonImmutable::createFromFormat('!Y-m', $validated['journal_month']);
            $query->whereBetween('journal_date', [$start->startOfDay(), $start->endOfMonth()]);
        } elseif (($validated['journal_date'] ?? null) !== null) {
            $query->whereDate('journal_date', $validated['journal_date']);
        }

        $journals = $query->orderBy('journal_date')->get();
        if ($journals->isEmpty()) {
            throw ValidationException::withMessages(['journal_date' => 'Tidak ada jurnal pada filter yang dipilih.']);
        }

        $filename = 'laporan-jurnal-'.now()->format('Ymd-His').'.'.$format;

        if ($format === 'pdf') {
            return Pdf::loadView('academic.teaching-journals.report', compact('journals'))
                ->setPaper('a4', 'landscape')
                ->download($filename);
        }

        $template = TeachingJournalTemplate::where('is_active', true)->latest()->first();
        if ($template === null) {
            throw ValidationException::withMessages(['format' => 'Template jurnal DOCX belum diaktifkan.']);
        }
        $path = $reports->createDocx($template, $journals, $reports->absolutePath($template));

        return response()->download($path, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend(true);
    }

    private function payload(Request $request): array
    {
        $filters = $this->filters($request);
        $allowed = $this->allowedClassroomIds($request->user(), $filters['academic_year_id'], $filters['semester_id']);
        if ($filters['classroom_id'] !== null) {
            $this->ensureClassroomAccess($request->user(), $filters['classroom_id']);
        }
        $classroomIds = $filters['classroom_id'] !== null
            ? [$filters['classroom_id']]
            : ($allowed ?? Classroom::query()->where('academic_year_id', $filters['academic_year_id'])->where('is_active', true)->pluck('id')->all());

        $attendance = \App\Models\StudentAttendance::query()
            ->where('academic_year_id', $filters['academic_year_id'])
            ->where('semester_id', $filters['semester_id'])
            ->when($filters['classroom_id'], fn ($query, int $classroom) => $query->where('classroom_id', $classroom))
            ->when($filters['from_date'], fn ($query, string $date) => $query->whereDate('attendance_date', '>=', $date))
            ->when($filters['to_date'], fn ($query, string $date) => $query->whereDate('attendance_date', '<=', $date))
            ->when($allowed !== null, fn ($query) => $query->whereIn('classroom_id', $allowed))
            ->get()
            ->groupBy('classroom_id')
            ->map(fn ($rows) => $this->attendanceSummaryFromCollection($rows));

        $grades = \App\Models\StudentGrade::query()
            ->where('academic_year_id', $filters['academic_year_id'])
            ->where('semester_id', $filters['semester_id'])
            ->when($filters['classroom_id'], fn ($query, int $classroom) => $query->where('classroom_id', $classroom))
            ->when($allowed !== null, fn ($query) => $query->whereIn('classroom_id', $allowed))
            ->get()
            ->groupBy('classroom_id')
            ->map(fn ($rows) => $this->gradeSummaryFromCollection($rows));

        $journals = TeachingJournal::query()
            ->where('academic_year_id', $filters['academic_year_id'])
            ->where('semester_id', $filters['semester_id'])
            ->when($filters['classroom_id'], fn ($query, int $classroom) => $query->where('classroom_id', $classroom))
            ->when($filters['from_date'], fn ($query, string $date) => $query->whereDate('journal_date', '>=', $date))
            ->when($filters['to_date'], fn ($query, string $date) => $query->whereDate('journal_date', '<=', $date))
            ->when($allowed !== null, fn ($query) => $query->whereIn('classroom_id', $allowed))
            ->get()
            ->groupBy('classroom_id');

        $classes = Classroom::query()
            ->with('gradeLevel')
            ->whereIn('id', $classroomIds)
            ->orderBy('grade_level_id')
            ->orderBy('code')
            ->get()
            ->map(function (Classroom $classroom) use ($attendance, $grades, $journals): array {
            $journalsForClass = $journals->get((int) $classroom->id);

            return [
                'classroom_id' => $classroom->id,
                'classroom_name' => $classroom->display_name,
                'grade_level' => $classroom->gradeLevel?->name,
                'attendance' => $attendance->get((int) $classroom->id) ?? $this->emptyAttendance(),
                'grades' => $grades->get((int) $classroom->id) ?? $this->emptyGrade(),
                'journals' => [
                    'total' => $journalsForClass?->count() ?? 0,
                    'teachers' => $journalsForClass?->pluck('personnel_id')->unique()->count() ?? 0,
                    'subjects' => $journalsForClass?->pluck('academic_subject_id')->unique()->count() ?? 0,
                    'last_meeting' => $journalsForClass?->max('journal_date')?->toDateString(),
                ],
            ];
        });

        return ['classes' => $classes->all()];
    }

    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'academic_year_id' => ['nullable', 'integer', 'exists:academic_years,id'],
            'semester_id' => ['nullable', 'integer', 'exists:semesters,id'],
            'classroom_id' => ['nullable', 'integer', 'exists:classrooms,id'],
            'from_date' => ['nullable', 'date_format:Y-m-d'],
            'to_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $yearId = $validated['academic_year_id'] ?? (int) AcademicYear::where('is_active', true)->value('id');
        $semesterId = $validated['semester_id'] ?? (int) Semester::where('academic_year_id', $yearId)->where('is_active', true)->value('id');
        if ($semesterId <= 0) {
            throw ValidationException::withMessages(['semester_id' => 'Semester aktif untuk tahun ajaran ini belum diatur.']);
        }
        if (($validated['semester_id'] ?? null) !== null && ! Semester::whereKey($validated['semester_id'])->where('academic_year_id', $yearId)->exists()) {
            throw ValidationException::withMessages(['semester_id' => 'Semester tidak sesuai dengan tahun ajaran yang dipilih.']);
        }

        $semesterStart = Semester::whereKey($semesterId)->value('starts_at');
        $from = $validated['from_date'] ?? ($semesterStart ?: now('Asia/Jakarta')->startOfMonth()->toDateString());
        $to = $validated['to_date'] ?? now('Asia/Jakarta')->toDateString();

        return [
            'academic_year_id' => $yearId,
            'semester_id' => $semesterId,
            'classroom_id' => ($validated['classroom_id'] ?? null) !== null ? (int) $validated['classroom_id'] : null,
            'from_date' => $from,
            'to_date' => $to,
        ];
    }

    private function allowedClassroomIds($user, int $yearId, int $semesterId): ?array
    {
        if ($user->can('teaching-journals.view-all')) {
            return null;
        }
        $personnel = app(TeachingJournalService::class)->activePersonnel($user);
        if ($personnel === null) {
            return [];
        }

        return \App\Models\LessonSchedule::query()
            ->where('personnel_id', $personnel->id)
            ->where('academic_year_id', $yearId)
            ->where('semester_id', $semesterId)
            ->distinct()
            ->pluck('classroom_id')
            ->all();
    }

    private function ensureClassroomAccess($user, int $classroomId): void
    {
        $yearId = (int) Classroom::whereKey($classroomId)->value('academic_year_id');
        $semesterId = (int) Semester::where('academic_year_id', $yearId)->where('is_active', true)->value('id');
        $allowed = $this->allowedClassroomIds($user, $yearId, $semesterId);
        if ($allowed !== null && ! in_array($classroomId, $allowed, true)) {
            abort(403, 'Anda hanya memiliki akses pada rombel yang Anda ajari.');
        }
    }

    private function attendanceSummary($row): array
    {
        if ($row === null) {
            return $this->emptyAttendance();
        }

        return [
            'total' => (int) $row->total,
            'present' => (int) $row->present,
            'sick' => (int) $row->sick,
            'permitted' => (int) $row->permitted,
            'absent' => (int) $row->absent,
        ];
    }

    private function attendanceSummaryFromCollection($rows): array
    {
        return [
            'total' => $rows->count(),
            'present' => $rows->where('status', 'present')->count(),
            'sick' => $rows->where('status', 'sick')->count(),
            'permitted' => $rows->where('status', 'permitted')->count(),
            'absent' => $rows->where('status', 'absent')->count(),
        ];
    }

    private function gradeSummary($row): array
    {
        if ($row === null) {
            return $this->emptyGrade();
        }

        return [
            'total' => (int) $row->total,
            'average_score' => round((float) $row->average_score, 2),
            'a' => (int) $row->a,
            'b' => (int) $row->b,
            'c' => (int) $row->c,
            'd' => (int) $row->d,
        ];
    }

    private function gradeSummaryFromCollection($rows): array
    {
        $total = $rows->count();
        $scores = $rows->pluck('score')->map(fn ($score) => (float) $score);

        return [
            'total' => $total,
            'average_score' => $total > 0 ? round($scores->avg(), 2) : 0.0,
            'a' => $scores->filter(fn ($score) => $score >= 90)->count(),
            'b' => $scores->filter(fn ($score) => $score >= 80 && $score < 90)->count(),
            'c' => $scores->filter(fn ($score) => $score >= 70 && $score < 80)->count(),
            'd' => $scores->filter(fn ($score) => $score < 70)->count(),
        ];
    }

    private function emptyAttendance(): array
    {
        return ['total' => 0, 'present' => 0, 'sick' => 0, 'permitted' => 0, 'absent' => 0];
    }

    private function emptyGrade(): array
    {
        return ['total' => 0, 'average_score' => 0.0, 'a' => 0, 'b' => 0, 'c' => 0, 'd' => 0];
    }
}