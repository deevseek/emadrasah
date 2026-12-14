<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pmbm;

use App\Http\Controllers\Controller;
use App\Models\PmbmApplicant;
use App\Models\PmbmPeriod;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    private function query(Request $request)
    {
        return PmbmApplicant::query()->with('period.academicYear', 'fitting', 'interview')->whereNotNull('submitted_at')
            ->when($request->filled('period'), fn ($q) => $q->where('pmbm_period_id', $request->integer('period')))
            ->when($request->filled('source'), fn ($q) => $q->where('registration_source', $request->input('source')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')));
    }

    public function index(Request $request)
    {
        abort_unless($request->user()?->can('pmbm.report.view'), 403);
        $periods = PmbmPeriod::query()->with('academicYear')->latest()->get();
        $rows = $this->query($request)->latest()->paginate(30)->withQueryString();
        return view('pmbm.admin.report', compact('periods', 'rows'));
    }

    public function export(Request $request)
    {
        abort_unless($request->user()?->can('pmbm.report.export'), 403);
        return response()->streamDownload(function () use ($request): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Nomor', 'Nama', 'Tahun Pelajaran', 'Sumber', 'Status', 'Total Biaya', 'Terbayar', 'Sisa', 'Fitting', 'Wawancara']);
            $this->query($request)->orderBy('id')->chunk(500, function ($rows) use ($output): void {
                foreach ($rows as $row) fputcsv($output, [$row->registration_number, $this->csvSafe($row->full_name), $row->period?->academicYear?->name ?? 'Tahun ajaran tidak tersedia', $row->registration_source, $row->status->value, $row->total_fee, $row->paid_amount, $row->remaining_amount, $row->fitting?->completed_at?->format('Y-m-d H:i') ?? '', $row->interview?->completed_at?->format('Y-m-d H:i') ?? '']);
            });
            fclose($output);
        }, 'laporan-pmbm.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function csvSafe(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
