<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pmbm;

use App\Http\Controllers\Controller;
use App\Models\PmbmApplicant;
use App\Models\PmbmPeriod;
use App\Services\Pmbm\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ReportController extends Controller
{
    private function query(Request $request)
    {
        return PmbmApplicant::query()
            ->with('period.academicYear', 'period.feeItems', 'fitting', 'interview')
            ->whereNotNull('submitted_at')
            ->when($request->filled('period'), fn ($q) => $q->where('pmbm_period_id', $request->integer('period')))
            ->when($request->filled('source'), fn ($q) => $q->where('registration_source', $request->input('source')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')));
    }

    public function index(Request $request, PaymentService $payments)
    {
        abort_unless($request->user()?->can('pmbm.report.view'), 403);
        $periods = PmbmPeriod::query()->with('academicYear')->latest()->get();
        $rows = $this->query($request)->latest()->paginate(30)->withQueryString();
        $this->hydratePaymentSummaries($rows->getCollection(), $payments);

        return view('pmbm.admin.report', compact('periods', 'rows'));
    }

    public function export(Request $request, PaymentService $payments)
    {
        abort_unless($request->user()?->can('pmbm.report.export'), 403);

        return response()->streamDownload(function () use ($request, $payments): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Nomor', 'Nama', 'Tahun Pelajaran', 'Sumber', 'Status', 'Total Biaya', 'Terbayar', 'Sisa', 'Fitting', 'Wawancara']);
            $this->query($request)->orderBy('id')->chunk(500, function ($rows) use ($output, $payments): void {
                $this->hydratePaymentSummaries($rows, $payments);
                foreach ($rows as $row) {
                    fputcsv($output, [
                        $row->registration_number,
                        $this->csvSafe($row->full_name),
                        $row->period?->academicYear?->name ?? 'Tahun ajaran tidak tersedia',
                        $row->registration_source,
                        $row->getRawOriginal('status') ?: $row->status->value,
                        $row->total_fee,
                        $row->paid_amount,
                        $row->remaining_amount,
                        $row->fitting?->completed_at?->format('Y-m-d H:i') ?? '',
                        $row->interview?->completed_at?->format('Y-m-d H:i') ?? '',
                    ]);
                }
            });
            fclose($output);
        }, 'laporan-pmbm.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function hydratePaymentSummaries(Collection $rows, PaymentService $payments): void
    {
        if ($rows->isEmpty() || ! Schema::hasTable('pmbm_payments')) {
            return;
        }

        $hasModernKey = Schema::hasColumn('pmbm_payments', 'pmbm_applicant_id');
        $hasLegacyKey = Schema::hasColumn('pmbm_payments', 'applicant_id');
        if (! $hasModernKey && ! $hasLegacyKey) {
            return;
        }

        $ids = $rows->pluck('id')->all();
        $keyExpr = match (true) {
            $hasModernKey && $hasLegacyKey => 'COALESCE(pmbm_applicant_id, applicant_id)',
            $hasModernKey => 'pmbm_applicant_id',
            default => 'applicant_id',
        };

        $verifiedTotals = DB::table('pmbm_payments')
            ->selectRaw("{$keyExpr} as resolved_applicant_id, SUM(amount) as total_paid")
            ->where('status', 'verified')
            ->where(function ($q) use ($ids, $hasModernKey, $hasLegacyKey): void {
                if ($hasModernKey) {
                    $q->whereIn('pmbm_applicant_id', $ids);
                }
                if ($hasLegacyKey) {
                    $hasModernKey ? $q->orWhereIn('applicant_id', $ids) : $q->whereIn('applicant_id', $ids);
                }
            })
            ->groupByRaw($keyExpr)
            ->pluck('total_paid', 'resolved_applicant_id');

        foreach ($rows as $row) {
            $row->setAttribute('verified_paid_amount', (int) ($verifiedTotals[$row->id] ?? 0));
            foreach ($payments->paymentSummary($row) as $attribute => $value) {
                $row->setAttribute($attribute, $value);
            }
        }
    }

    private function csvSafe(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}