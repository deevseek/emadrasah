<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1\Hrd;

use App\Enums\Hrd\AttendanceStatus;
use App\Http\Controllers\Api\Mobile\V1\Concerns\Paginates;
use App\Http\Requests\Hrd\AttendanceChallengeRequest;
use App\Http\Requests\Hrd\SelfAttendanceRequest;
use App\Http\Requests\Hrd\VerifyAttendanceFaceRequest;
use App\Http\Resources\Mobile\PersonnelAttendanceResource;
use App\Http\Resources\Mobile\PersonnelResource;
use App\Models\Personnel;
use App\Models\PersonnelAttendance;
use App\Services\Hrd\AttendanceSecurityService;
use App\Services\Hrd\AttendanceService;
use App\Services\Personnel\ResolvePersonnelAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AttendanceController
{
    use Paginates;

    public function index(Request $request): JsonResponse
    {
        abort_unless(
            $request->user()?->can('personnel-attendance.view') === true || $request->user()?->can('personnel-attendance.view-all') === true,
            403,
            'Anda tidak memiliki izin melihat absensi pegawai.'
        );

        $query = PersonnelAttendance::query()->with('personnel');
        if ($request->user()?->can('personnel-attendance.view-all') !== true) {
            $query->where('personnel_id', $this->personnel($request)->id);
        }
        if ($request->filled('status')) {
            abort_unless(in_array($request->query('status'), array_column(AttendanceStatus::cases(), 'value'), true), 422, 'Status absensi tidak valid.');
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('method')) {
            $query->where('method', $request->query('method'));
        }
        if ($request->filled('shift_number')) {
            $query->where('shift_number', (int) $request->query('shift_number'));
        }
        if ($request->filled('date_from')) {
            $query->whereDate('attendance_date', '>=', $request->query('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->whereDate('attendance_date', '<=', $request->query('date_to'));
        }
        if ($search = trim((string) $request->query('search', ''))) {
            $query->whereHas('personnel', fn ($builder) => $builder->where('full_name', 'like', "%{$search}%"));
        }

        $sort = (string) $request->query('sort', 'attendance_date');
        if (! in_array($sort, ['attendance_date', 'check_in_time', 'shift_number'], true)) {
            $sort = 'attendance_date';
        }
        $direction = $request->query('direction') === 'asc' ? 'asc' : 'desc';

        return response()->json($this->paginated(
            $query->orderBy($sort, $direction)->orderBy('id'),
            $request,
            PersonnelAttendanceResource::class
        ));
    }

    public function today(Request $request): JsonResponse
    {
        $personnel = $this->personnel($request);
        $rows = $personnel->attendances()
            ->whereDate('attendance_date', today())
            ->orderBy('shift_number')
            ->get();

        return response()->json([
            'data' => [
                'personnel' => new PersonnelResource($personnel),
                'attendances' => PersonnelAttendanceResource::collection($rows),
                'summary' => [
                    'checked_in' => $rows->whereNotNull('check_in_time')->count(),
                    'checked_out' => $rows->whereNotNull('check_out_time')->count(),
                    'pending' => $rows->filter(fn ($row) => $row->check_in_time !== null && $row->check_out_time === null)->count(),
                ],
            ],
            'message' => 'Absensi hari ini dimuat.',
        ]);
    }

    public function show(Request $request, PersonnelAttendance $attendance): JsonResponse
    {
        abort_unless(
            $request->user()?->can('personnel-attendance.view') === true || $request->user()?->can('personnel-attendance.view-all') === true,
            403,
            'Anda tidak memiliki izin melihat absensi pegawai.'
        );
        if ($request->user()?->can('personnel-attendance.view-all') !== true && $attendance->personnel_id !== $this->personnel($request)->id) {
            abort(404);
        }

        return response()->json([
            'data' => new PersonnelAttendanceResource($attendance->load('personnel')),
            'message' => 'Detail absensi dimuat.',
        ]);
    }

    public function challenge(AttendanceChallengeRequest $request, AttendanceSecurityService $security): JsonResponse
    {
        $personnel = $this->personnel($request);
        $challenge = $security->challenge(
            $request->user(),
            $personnel,
            (string) $request->input('action'),
            $request
        );

        return response()->json(['data' => $challenge, 'message' => 'Challenge absensi dibuat.']);
    }

    public function checkIn(SelfAttendanceRequest $request, AttendanceService $service): JsonResponse
    {
        return $this->submit($request, $service, 'check_in');
    }

    public function checkOut(SelfAttendanceRequest $request, AttendanceService $service): JsonResponse
    {
        return $this->submit($request, $service, 'check_out');
    }

    public function faceVerify(VerifyAttendanceFaceRequest $request, AttendanceSecurityService $security): JsonResponse
    {
        $verification = $security->verifyFace(
            $request->user(),
            $this->personnel($request),
            (string) $request->input('challenge_id'),
            (string) $request->input('nonce'),
            $request->file('snapshots'),
            $request
        );

        return response()->json([
            'data' => [
                'verified' => true,
                'confidence' => (float) $verification->confidence,
                'valid_frames' => $verification->valid_frames,
                'matched_frames' => $verification->matched_frames,
                'expires_at' => $verification->expires_at?->toIso8601String(),
            ],
            'message' => 'Verifikasi wajah berhasil.',
        ]);
    }

    private function submit(SelfAttendanceRequest $request, AttendanceService $service, string $action): JsonResponse
    {
        $row = $service->submit($this->personnel($request), $request->user(), $action, $request->validated(), $request);

        return response()->json([
            'data' => [
                'message' => $action === 'check_in' ? 'Check-in berhasil dicatat.' : 'Check-out berhasil dicatat.',
                'attendance' => new PersonnelAttendanceResource($row->refresh()),
            ],
            'message' => $action === 'check_in' ? 'Check-in berhasil dicatat.' : 'Check-out berhasil dicatat.',
        ]);
    }

    private function personnel(Request $request): Personnel
    {
        $personnel = app(ResolvePersonnelAccount::class)->handle($request->user());
        abort_if($personnel === null, 403, 'Akun belum terhubung dengan data personalia aktif.');

        return $personnel;
    }
}
