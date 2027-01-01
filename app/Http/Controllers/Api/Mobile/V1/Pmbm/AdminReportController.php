<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1\Pmbm;

use App\Http\Controllers\Controller;
use App\Http\Resources\Mobile\PmbmApplicantResource;
use App\Models\Pmbm\PmbmApplicant;
use App\Services\Pmbm\PmbmPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AdminReportController extends Controller
{
    public function summary(Request $request): JsonResponse
    {
        abort_unless($request->user()?->can('pmbm.report.view'), 403, 'Anda tidak memiliki izin melihat laporan.');
        $query = $this->query($request);
        $counts = (clone $query)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $applicantIds = (clone $query)->pluck('id');
        $verifiedPayments = (float) \App\Models\Pmbm\PmbmPayment::query()
            ->whereIn('pmbm_applicant_id', $applicantIds)
            ->where('status', 'verified')
            ->sum('amount');

        $statuses = collect(\App\Enums\Pmbm\ApplicantStatus::cases())->map(fn ($status): array => [
            'code' => $status->value,
            'label' => $status->label(),
            'total' => (int) ($counts[$status->value] ?? 0),
        ])->values();

        $totals = ['total_fee' => 0.0, 'verified_payments' => 0.0, 'remaining' => 0.0];
        foreach ($query->orderBy('id')->cursor() as $applicant) {
            $summary = app(PmbmPaymentService::class)->summary($applicant);
            $totals['total_fee'] += $summary['total'];
            $totals['verified_payments'] += $summary['verified'];
            $totals['remaining'] += $summary['remaining'];
        }

        return response()->json([
            'data' => [
                'total' => (int) $counts->sum(),
                'statuses' => $statuses,
                'verified_payments' => round($verifiedPayments, 2),
                'totals' => [
                    'total_fee' => round($totals['total_fee'], 2),
                    'verified_payments' => round($totals['verified_payments'], 2),
                    'remaining' => round($totals['remaining'], 2),
                ],
            ],
            'message' => 'Ringkasan laporan dimuat.',
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()?->can('pmbm.report.view'), 403, 'Anda tidak memiliki izin melihat laporan.');
        $query = $this->query($request)->orderByDesc('submitted_at')->orderByDesc('id');
        $perPage = max(1, min((int) $request->integer('per_page', 20), 100));
        $result = $query->paginate($perPage, ['*'], 'page', max(1, (int) $request->integer('page', 1)));

        return response()->json([
            'data' => PmbmApplicantResource::collection($result->getCollection())->resolve(),
            'meta' => ['pagination' => [
                'current_page' => $result->currentPage(),
                'per_page' => $result->perPage(),
                'total' => $result->total(),
                'last_page' => $result->lastPage(),
                'from' => (($result->currentPage() - 1) * $result->perPage()) + 1,
                'to' => min($result->currentPage() * $result->perPage(), $result->total()),
            ]],
            'message' => 'Daftar laporan dimuat.',
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        abort_unless($request->user()?->can('pmbm.report.export'), 403, 'Anda tidak memiliki izin mengekspor laporan.');
        $query = $this->query($request)->orderBy('id');

        return response()->streamDownload(function () use ($query): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, [
                'Nomor', 'Nama', 'Tahun Pelajaran', 'Status', 'Total Biaya', 'Terbayar', 'Sisa',
                'Fitting', 'Wawancara', 'Keputusan', 'Dipublikasikan',
            ]);

            $query->chunk(500, function ($rows) use ($output): void {
                foreach ($rows as $applicant) {
                    $summary = app(PmbmPaymentService::class)->summary($applicant);
                    fputcsv($output, [
                        $applicant->registration_number,
                        $applicant->full_name,
                        $applicant->academicYear?->name ?? '',
                        $applicant->status->label(),
                        round($summary['total'], 2),
                        round($summary['verified'], 2),
                        round($summary['remaining'], 2),
                        $applicant->fitting?->completed_at?->toDateString() ?? '',
                        $applicant->interview?->completed_at?->toDateString() ?? '',
                        $applicant->decision?->decision ?? '',
                        $applicant->decision?->published_at?->toDateString() ?? '',
                    ]);
                }
            });
            fclose($output);
        }, 'laporan-pmbm.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function query(Request $request)
    {
        $query = PmbmApplicant::query()->with(['academicYear', 'period', 'fitting', 'interview', 'decision']);

        if ($request->filled('academic_year_id')) $query->where('academic_year_id', $request->integer('academic_year_id'));
        if ($request->filled('period_id')) $query->where('pmbm_period_id', $request->integer('period_id'));
        if ($request->filled('status')) $query->where('status', $request->query('status'));
        if ($request->filled('source')) $query->where('registration_source', $request->query('source'));
        if ($request->filled('gender')) $query->where('gender', $request->query('gender'));
        if ($request->filled('date_from')) $query->whereDate('submitted_at', '>=', $request->query('date_from'));
        if ($request->filled('date_to')) $query->whereDate('submitted_at', '<=', $request->query('date_to'));
        if ($request->filled('search')) {
            $search = (string) $request->query('search');
            $query->where(function ($inner) use ($search): void {
                $inner->where('registration_number', 'like', "%{$search}%")
                    ->orWhere('full_name', 'like', "%{$search}%")
                    ->orWhere('nik', 'like', "%{$search}%")
                    ->orWhere('nisn', 'like', "%{$search}%");
            });
        }

        return $query;
    }
}