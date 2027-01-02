<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Api\Mobile\V1\Concerns\ApiResponse;
use App\Http\Controllers\Api\Mobile\V1\Concerns\Paginates;
use App\Http\Requests\Academic\TeachingJournalAttachmentRequest;
use App\Http\Requests\Academic\TeachingJournalRequest;
use App\Http\Resources\Mobile\TeachingJournalAttachmentResource;
use App\Http\Resources\Mobile\TeachingJournalResource;
use App\Models\AcademicYear;
use App\Models\LessonSchedule;
use App\Models\Semester;
use App\Models\TeachingJournal;
use App\Models\TeachingJournalAttachment;
use App\Models\User;
use App\Services\Academic\TeachingJournalAccessService;
use App\Services\Academic\TeachingJournalAttachmentService;
use App\Services\Academic\TeachingJournalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class TeachingJournalController extends Controller
{
    use ApiResponse;
    use Paginates;

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $viewAll = $user->can('teaching-journals.view-all');
        $personnel = app(TeachingJournalService::class)->activePersonnel($user);

        [$yearId, $semesterId] = $this->period($request);

        $query = TeachingJournal::query()
            ->with(['academicYear', 'semester', 'classroom.gradeLevel', 'subject', 'personnel'])
            ->where('academic_year_id', $yearId)
            ->where('semester_id', $semesterId)
            ->withCount(['attendances', 'attachments']);

        if (! $viewAll) {
            if ($personnel === null) {
                return response()->json($this->error('Akun Anda belum terhubung dengan Data Personalia.', 403, [], 'NO_PERSONNEL'), 403);
            }
            $query->where('personnel_id', $personnel->id);
        }

        if ($request->filled('classroom_id')) {
            $query->where('classroom_id', (int) $request->query('classroom_id'));
        }
        if ($request->filled('academic_subject_id')) {
            $query->where('academic_subject_id', (int) $request->query('academic_subject_id'));
        }
        if ($request->filled('personnel_id')) {
            if (! $viewAll && (int) $request->query('personnel_id') !== (int) $personnel->id) {
                return response()->json($this->error('Anda hanya dapat melihat jurnal milik sendiri.', 403, [], 'FORBIDDEN'), 403);
            }
            $query->where('personnel_id', (int) $request->query('personnel_id'));
        }

        if ($request->input('period') === 'monthly') {
            $month = $request->validate(['journal_month' => ['required', 'date_format:Y-m']])['journal_month'];
            $start = \Carbon\CarbonImmutable::createFromFormat('!Y-m', $month);
            $query->whereBetween('journal_date', [$start->startOfDay(), $start->endOfMonth()]);
        } elseif ($request->filled('journal_date')) {
            $query->whereDate('journal_date', $request->date('journal_date'));
        }

        $query->orderByDesc('journal_date')->orderByDesc('id');

        $result = $this->paginated($query, $request, TeachingJournalResource::class, 20);

        return response()->json($this->ok($result['data'], 'Daftar jurnal mengajar berhasil diambil.', $result['meta']), 200);
    }

    public function show(Request $request, string $teaching_journal): JsonResponse
    {
        $journal = TeachingJournal::query()
            ->with(['academicYear', 'semester', 'classroom.gradeLevel', 'subject', 'personnel', 'attendances.student', 'attachments'])
            ->findOrFail($teaching_journal);

        $this->ensureView($request, $journal);

        return response()->json($this->ok(new TeachingJournalResource($journal), 'Data jurnal mengajar berhasil diambil.'), 200);
    }

    public function store(TeachingJournalRequest $request): JsonResponse
    {
        $this->ensureTaught($request->user(), $request->validated());

        $journal = app(TeachingJournalService::class)->save($request->validated(), $request->user());
        $journal->load(['academicYear', 'semester', 'classroom.gradeLevel', 'subject', 'personnel', 'attendances.student', 'attachments']);

        return response()->json($this->ok(new TeachingJournalResource($journal), 'Jurnal mengajar berhasil disimpan.'), 201);
    }

    public function update(TeachingJournalRequest $request, TeachingJournal $teachingJournal): JsonResponse
    {
        $data = $request->validated();
        $this->ensureTaught($request->user(), $data, $teachingJournal);

        $journal = app(TeachingJournalService::class)->save($data, $request->user(), $teachingJournal);
        $journal->load(['academicYear', 'semester', 'classroom.gradeLevel', 'subject', 'personnel', 'attendances.student', 'attachments']);

        return response()->json($this->ok(new TeachingJournalResource($journal), 'Jurnal mengajar berhasil diperbarui.'), 200);
    }

    public function attach(TeachingJournalAttachmentRequest $request, TeachingJournal $teachingJournal): JsonResponse
    {
        app(TeachingJournalAccessService::class)->ensureManage($request->user(), $teachingJournal);
        $validated = $request->validated();
        $files = $validated['files'] ?? [];
        $driveUrl = $validated['assignment_drive_url'] ?? null;
        $removeIds = $validated['remove_assignment_attachments'] ?? [];

        if ($files === [] && $driveUrl === null && $removeIds === []) {
            throw ValidationException::withMessages(['files' => 'Tidak ada file atau lampiran yang dipilih.']);
        }

        $newPaths = [];
        try {
            DB::transaction(function () use ($teachingJournal, $files, $driveUrl, $removeIds, $request, &$newPaths): void {
                app(TeachingJournalAttachmentService::class)->sync($teachingJournal, $files, $driveUrl, $removeIds, $newPaths);
                activity('akademik')->causedBy($request->user())->performedOn($teachingJournal)
                    ->withProperties(['jumlah_file' => count($files), 'drive' => filled($driveUrl), 'dihapus' => count($removeIds)])
                    ->log('Menambahkan lampiran jurnal mengajar');
            });
        } catch (Throwable $exception) {
            if ($newPaths !== []) {
                Storage::disk('local')->delete($newPaths);
            }
            throw $exception;
        }

        $teachingJournal->load('attachments');

        return response()->json($this->ok([
            'attachments' => TeachingJournalAttachmentResource::collection($teachingJournal->attachments),
            'attachments_count' => $teachingJournal->attachments->count(),
        ], 'Lampiran jurnal berhasil ditambahkan.'), 201);
    }

    public function downloadAttachment(Request $request, TeachingJournal $teachingJournal, TeachingJournalAttachment $attachment)
    {
        $this->ensureView($request, $teachingJournal);
        abort_unless((int) $attachment->teaching_journal_id === (int) $teachingJournal->id && filled($attachment->path), 404);
        abort_unless(Storage::disk('local')->exists($attachment->path), 404);

        return Storage::disk('local')->download($attachment->path, $attachment->original_name, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Request $request, TeachingJournal $teachingJournal): JsonResponse
    {
        app(TeachingJournalService::class)->delete($teachingJournal, $request->user());

        return response()->json($this->ok(null, 'Jurnal mengajar berhasil dihapus.'), 200);
    }

    private function period(Request $request): array
    {
        $yearId = $request->integer('academic_year_id') ?: (int) AcademicYear::where('is_active', true)->value('id');
        if ($request->filled('academic_year_id') && ! AcademicYear::whereKey($yearId)->exists()) {
            throw ValidationException::withMessages(['academic_year_id' => 'Tahun ajaran yang dipilih tidak ditemukan.']);
        }

        $semesterId = $request->integer('semester_id') ?: (int) Semester::where('academic_year_id', $yearId)->where('is_active', true)->value('id');
        if ($request->filled('semester_id') && ! Semester::whereKey($semesterId)->where('academic_year_id', $yearId)->exists()) {
            throw ValidationException::withMessages(['semester_id' => 'Semester tidak sesuai dengan tahun ajaran yang dipilih.']);
        }
        if ($semesterId <= 0) {
            throw ValidationException::withMessages(['semester_id' => 'Semester aktif untuk tahun ajaran ini belum diatur.']);
        }

        return [$yearId, $semesterId];
    }

    private function ensureView(Request $request, TeachingJournal $journal): void
    {
        $user = $request->user();
        if (! $user->can('teaching-journals.view')) {
            abort(403, 'Anda tidak memiliki izin melihat jurnal mengajar.');
        }
        if ($user->can('teaching-journals.view-all')) {
            return;
        }
        $personnel = app(TeachingJournalService::class)->activePersonnel($user);
        abort_unless($personnel !== null && (int) $journal->personnel_id === (int) $personnel->id, 403, 'Anda hanya dapat melihat jurnal milik sendiri.');
    }

    private function ensureTaught(User $user, array $data, ?TeachingJournal $journal = null): void
    {
        if ($user->can('teaching-journals.view-all')) {
            return;
        }
        $personnel = app(TeachingJournalService::class)->activePersonnel($user);
        if ($personnel === null) {
            throw new \Illuminate\Auth\Access\AuthorizationException(TeachingJournalService::NO_PERSONNEL);
        }

        $classroomId = (int) ($data['classroom_id'] ?? $journal?->classroom_id);
        $subjectId = (int) ($data['academic_subject_id'] ?? $journal?->academic_subject_id);
        $semesterId = (int) ($data['semester_id'] ?? $journal?->semester_id);
        $yearId = (int) ($data['academic_year_id'] ?? $journal?->academic_year_id);

        $owned = LessonSchedule::query()
            ->where('personnel_id', $personnel->id)
            ->where('classroom_id', $classroomId)
            ->where('academic_subject_id', $subjectId)
            ->where('semester_id', $semesterId)
            ->where('academic_year_id', $yearId)
            ->where('active', true)
            ->exists();

        if (! $owned) {
            throw new \Illuminate\Auth\Access\AuthorizationException('Anda hanya dapat membuat jurnal untuk kelas dan mata pelajaran yang Anda ajari.');
        }
    }
}