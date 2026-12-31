<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1\Hrd;

use App\Http\Requests\Hrd\HrdReportFilterRequest;
use App\Http\Resources\Mobile\PersonnelAttendanceResource;
use App\Services\Hrd\HrdReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

final class ReportController
{
    public function index(HrdReportFilterRequest $request, HrdReportService $reports): JsonResponse
    {
        abort_unless(
            $request->user()?->can('personnel-attendance.report') === true || $request->user()?->can('personnel-payroll.report') === true,
            403,
            'Anda tidak memiliki izin melihat laporan HRD.'
        );

        [$start, $end] = $request->period();
        $data = $reports->data($start, $end);

        $payroll = $data['payrollSummary']?->only(['employees', 'base', 'allowance', 'deductions', 'cash_advance', 'net']) ?? [];
        $cashAdvances = $data['advanceSummary']?->only(['disbursed', 'paid', 'remaining']) ?? [];
        $minutes = $data['minutes']?->only(['late', 'overtime']) ?? [];
        $summaries = [$payroll, $cashAdvances, $minutes];
        foreach ($summaries as &$summary) {
            foreach ($summary as $key => $value) {
                if (is_numeric($value)) {
                    $summary[$key] = (float) $value;
                }
            }
        }
        unset($summary);
        [$payroll, $cashAdvances, $minutes] = $summaries;

        $summary = [
            'attendances' => [
                'total' => (int) $data['attendanceSummary']->sum(),
                'by_status' => $data['attendanceSummary']->all(),
            ],
            'payroll' => $payroll,
            'leaves' => $data['leaveSummary']->all(),
            'cash_advances' => $cashAdvances,
            'minutes' => $minutes,
        ];

        return response()->json([
            'data' => [
                'period' => ['start' => $start->toDateString(), 'end' => $end->toDateString()],
                'summary' => $summary,
                'attendance_recap' => $data['attendanceRecap']->map(fn ($row): array => [
                    'personnel_id' => $row->id ?? null,
                    'full_name' => $row->full_name,
                    'recorded_days' => (int) $row->recorded_days,
                    'present_count' => (int) $row->present_count,
                    'late_count' => (int) $row->late_count,
                    'excused_count' => (int) $row->excused_count,
                    'official_duty_count' => (int) $row->official_duty_count,
                    'absent_count' => (int) $row->absent_count,
                    'late_minutes' => (int) $row->late_minutes,
                    'overtime_minutes' => (int) $row->overtime_minutes,
                ])->values(),
                'attendances' => PersonnelAttendanceResource::collection($data['attendances']),
            ],
            'message' => 'Laporan HRD dimuat.',
        ]);
    }
}
