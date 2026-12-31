<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Api\Mobile\V1\Concerns\ApiResponse;
use App\Models\AcademicYear;
use App\Models\Personnel;
use App\Models\PersonnelLeaveRequest;
use App\Models\PmbmApplicant;
use App\Models\SchoolProfile;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\StudentLeaveRequest;
use App\Models\User;
use App\Models\Finance\StudentInvoice;
use App\Services\Academic\LessonScheduleService;
use App\Services\ParentPortal\GuardianAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class DashboardController extends Controller
{
    use ApiResponse;

    public function show(Request $request, GuardianAccessService $access, LessonScheduleService $lessons): JsonResponse
    {
        $user = $request->user();
        $year = AcademicYear::query()->where('is_active', true)->first();
        $semester = $year === null ? null : Semester::query()->where('academic_year_id', $year->id)->where('is_active', true)->first();

        $base = [
            'school' => $this->schoolSummary(),
            'academic' => [
                'year' => $year === null ? null : ['id' => $year->id, 'name' => $year->name],
                'semester' => $semester === null ? null : ['id' => $semester->id, 'name' => $semester->name],
            ],
        ];

        if ($user->can('parent.dashboard.view')) {
            return response()->json($this->ok($this->parentDashboard($user, $access, $lessons, $year, $semester) + $base, 'Dashboard orang tua berhasil diambil.'));
        }

        return response()->json($this->ok($this->staffDashboard($user, $base), 'Dashboard berhasil diambil.'));
    }

    private function schoolSummary(): array
    {
        $profile = SchoolProfile::query()->first();

        return [
            'name' => $profile?->name ?? config('app.name'),
            'logo_url' => $profile?->logo_path ? asset('storage/'.$profile->logo_path) : null,
        ];
    }

    private function parentDashboard(User $user, GuardianAccessService $access, LessonScheduleService $lessons, ?AcademicYear $year, ?Semester $semester): array
    {
        $guardian = $access->guardianOrNull($user);
        $children = $guardian?->students()
            ->orderBy('full_name')
            ->get()
            ->map(fn ($student): array => [
                'id' => $student->id,
                'full_name' => $student->full_name,
                'nisn' => $student->nisn,
                'class_name' => $student->getCurrentClassroomNameAttribute(),
            ])->all();

        $requested = (int) $request->input('student_id', 0);
        $student = $guardian === null ? null : $guardian->students()->find($requested);
        if ($student === null && $guardian !== null) {
            $student = $guardian->students()->first();
        }

        $selected = null;
        $today = [
            'attendance' => null,
            'next_schedule' => null,
            'leave_requests' => [],
        ];
        $unpaid = ['count' => 0, 'total' => 0, 'items' => []];

        if ($student !== null) {
            $student = $access->student($user, $student->id);
            $membership = $student->activeClassroomMembership;

            $attendance = StudentAttendance::query()
                ->where('student_id', $student->id)
                ->whereDate('attendance_date', now('Asia/Jakarta')->toDateString())
                ->first();

            $today['attendance'] = $attendance === null ? null : [
                'id' => $attendance->id,
                'status' => $attendance->status,
                'date' => $attendance->attendance_date->toDateString(),
            ];

            if ($membership !== null && $year !== null && $semester !== null) {
                $schedule = $lessons->currentAndNext($membership->classroom_id, $semester->id);
                $today['next_schedule'] = $schedule['next'] ?? null;
            }

            $today['leave_requests'] = StudentLeaveRequest::query()
                ->where('student_id', $student->id)
                ->where('status', 'pending')
                ->latest('submitted_at')
                ->limit(5)
                ->get()
                ->map(fn ($request): array => [
                    'id' => $request->id,
                    'start_date' => $request->start_date?->toDateString(),
                    'end_date' => $request->end_date?->toDateString(),
                    'reason' => $request->reason,
                    'status' => $request->status,
                ])->all();

            $invoices = StudentInvoice::query()
                ->where('student_id', $student->id)
                ->where('outstanding_amount', '>', 0)
                ->orderBy('due_date')
                ->limit(5)
                ->get();

            $unpaid = [
                'count' => $invoices->count(),
                'total' => (float) $invoices->sum('outstanding_amount'),
                'items' => $invoices->map(fn ($invoice): array => [
                    'id' => $invoice->id,
                    'description' => $invoice->billing_month?->translatedFormat('F Y'),
                    'due_date' => $invoice->due_date?->toDateString(),
                    'outstanding_amount' => (float) $invoice->outstanding_amount,
                ])->all(),
            ];
        }

        return [
            'role' => 'orang_tua',
            'children' => $children,
            'selected_student' => $selected = $student === null ? null : [
                'id' => $student->id,
                'full_name' => $student->full_name,
                'nisn' => $student->nisn,
                'class_name' => $student->getCurrentClassroomNameAttribute(),
            ],
            'today' => $today,
            'unpaid_invoices' => $unpaid,
            'unread_notifications' => $user->unreadNotifications()->count(),
        ];
    }

    private function staffDashboard(User $user, array $base): array
    {
        $cards = [];
        $pending = [];

        if ($user->can('students.view')) {
            $cards['students'] = Student::query()->where('status', 'active')->count();
        }
        if ($user->can('personnel.view')) {
            $cards['personnel'] = Personnel::query()->where('is_active', true)->count();
        }
        if ($user->can('personnel-leave.view-all')) {
            $cards['pending_leave_requests'] = PersonnelLeaveRequest::query()->where('status', 'pending')->count();
        }
        if ($user->can('personnel-payroll.view')) {
            $cards['pending_payrolls'] = \App\Models\PersonnelPayroll::query()->where('status', 'draft')->count();
        }
        if ($user->can('finance.invoice.view')) {
            $cards['unpaid_invoices'] = StudentInvoice::query()->where('outstanding_amount', '>', 0)->count();
        }
        if ($user->can('pmbm.applicant.view')) {
            $cards['pmbm_applicants'] = PmbmApplicant::query()->whereIn('status', ['draft', 'submitted', 'verified'])->count();
            $pending['pmbm_applicants'] = $cards['pmbm_applicants'];
        }
        if ($user->can('academic-attendance.view')) {
            $cards['attendance_today'] = StudentAttendance::query()
                ->whereDate('attendance_date', now('Asia/Jakarta')->toDateString())
                ->whereNull('checked_in_at')
                ->count();
        }

        return [
            'role' => 'staff',
            'cards' => $cards,
            'pending' => $pending,
            'today' => now('Asia/Jakarta')->toDateString(),
        ] + $base;
    }
}