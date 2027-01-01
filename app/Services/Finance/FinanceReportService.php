<?php

declare(strict_types=1);

namespace App\Services\Finance;

use App\Models\Finance\StudentInvoice;
use App\Models\Finance\StudentPayment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class FinanceReportService
{
    /**
     * @return array<string, mixed>
     */
    public function summary(Request $request): array
    {
        $invoices = $this->invoiceQuery($request);
        $payments = $this->paymentQuery($request);

        $invoiceTotals = (clone $invoices)->selectRaw(
            'count(*) as count, coalesce(sum(total), 0) as total, coalesce(sum(paid_amount), 0) as paid, coalesce(sum(outstanding_amount), 0) as outstanding'
        )->first();

        $statusRows = (clone $invoices)
            ->groupBy('status')
            ->selectRaw('status, count(*) as count, coalesce(sum(total), 0) as total')
            ->get();

        $paymentTotal = (float) (clone $payments)->sum('amount');
        $paymentCount = (clone $payments)->count();

        $methodRows = (clone $payments)
            ->groupBy('payment_method')
            ->selectRaw('payment_method, count(*) as count, coalesce(sum(amount), 0) as total')
            ->get();

        $sourceRows = (clone $payments)
            ->groupBy('source')
            ->selectRaw('source, count(*) as count, coalesce(sum(amount), 0) as total')
            ->get();

        $monthExpression = DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('%Y-%m', student_payments.paid_at)"
            : 'DATE_FORMAT(student_payments.paid_at, "%Y-%m")';
        $monthRows = (clone $payments)
            ->selectRaw($monthExpression.' as month, count(*) as count, coalesce(sum(student_payments.amount), 0) as total')
            ->groupBy('month')
            ->orderBy('month')
            ->get();

        $topStudents = (clone $payments)
            ->join('students', 'students.id', '=', 'student_payments.student_id')
            ->where('student_payments.status', 'succeeded')
            ->groupBy('students.id', 'students.full_name')
            ->selectRaw('students.id, students.full_name, count(*) as payments, coalesce(sum(student_payments.amount), 0) as total')
            ->orderByDesc('total')
            ->limit(10)
            ->get();

        return [
            'period' => $this->period($request),
            'invoices' => [
                'count' => (int) ($invoiceTotals->count ?? 0),
                'total' => (float) ($invoiceTotals->total ?? 0),
                'paid' => (float) ($invoiceTotals->paid ?? 0),
                'outstanding' => (float) ($invoiceTotals->outstanding ?? 0),
                'by_status' => $statusRows->mapWithKeys(fn ($row) => [$row->status => [
                    'count' => (int) $row->count,
                    'total' => (float) $row->total,
                ]])->all(),
            ],
            'payments' => [
                'count' => $paymentCount,
                'total' => $paymentTotal,
                'by_method' => $methodRows->mapWithKeys(fn ($row) => [$row->payment_method => [
                    'count' => (int) $row->count,
                    'total' => (float) $row->total,
                ]])->all(),
                'by_source' => $sourceRows->mapWithKeys(fn ($row) => [$row->source => [
                    'count' => (int) $row->count,
                    'total' => (float) $row->total,
                ]])->all(),
                'by_month' => $monthRows->mapWithKeys(fn ($row) => [$row->month => [
                    'count' => (int) $row->count,
                    'total' => (float) $row->total,
                ]])->all(),
            ],
            'top_students' => $topStudents->map(fn ($row) => [
                'id' => (int) $row->id,
                'full_name' => $row->full_name,
                'payments' => (int) $row->payments,
                'total' => (float) $row->total,
            ])->all(),
        ];
    }

    public function exportCsv(Request $request): string
    {
        $invoices = $this->invoiceQuery($request)->orderBy('issue_date')->orderBy('invoice_number');
        $payments = $this->paymentQuery($request)->orderBy('paid_at')->orderBy('payment_number');

        $lines = [
            ['jenis', 'nomor', 'nama_siswa', 'kelas', 'keterangan', 'jumlah', 'bayar', 'kurang_bayar', 'status', 'metode', 'sumber', 'tanggal'],
        ];

        foreach ($invoices->cursor() as $invoice) {
            $lines[] = [
                'tagihan',
                $invoice->invoice_number,
                $invoice->student?->full_name ?? '',
                $invoice->student?->activeClassroomMembership?->classroom?->display_name ?? '',
                'SPP/keuangan',
                (float) $invoice->total,
                (float) $invoice->paid_amount,
                (float) $invoice->outstanding_amount,
                $invoice->status,
                '',
                '',
                $invoice->issue_date?->toDateString() ?? '',
            ];
        }

        foreach ($payments->cursor() as $payment) {
            $lines[] = [
                'pembayaran',
                $payment->payment_number,
                $payment->student?->full_name ?? '',
                '',
                '',
                '',
                '',
                (float) $payment->amount,
                $payment->status,
                $payment->payment_method,
                $payment->source,
                $payment->paid_at?->toDateString() ?? '',
            ];
        }

        $handle = fopen('php://temp', 'r+');
        foreach ($lines as $line) {
            fputcsv($handle, $line);
        }
        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    private function invoiceQuery(Request $request)
    {
        $query = StudentInvoice::query()
            ->with(['student.activeClassroomMembership.classroom', 'items.feeType']);

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('student_id')) {
            $query->where('student_id', (int) $request->query('student_id'));
        }
        if ($request->filled('academic_year_id')) {
            $query->where('academic_year_id', (int) $request->query('academic_year_id'));
        }
        if ($request->filled('semester_id')) {
            $query->where('semester_id', (int) $request->query('semester_id'));
        }
        if ($request->filled('month')) {
            $query->whereMonth('billing_month', $this->monthValue($request->query('month')));
        }
        if ($request->filled('date_from')) {
            $query->whereDate('issue_date', '>=', $request->query('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->whereDate('issue_date', '<=', $request->query('date_to'));
        }
        if ($request->filled('classroom_id')) {
            $query->whereHas('student.activeClassroomMembership', fn ($q) => $q->where('classroom_id', (int) $request->query('classroom_id')));
        }
        if ($request->filled('fee_type_id')) {
            $query->whereHas('items', fn ($q) => $q->where('fee_type_id', (int) $request->query('fee_type_id')));
        }
        if ($request->filled('search')) {
            $search = (string) $request->query('search');
            $query->whereHas('student', fn ($q) => $q->where('full_name', 'like', "%{$search}%"));
        }

        return $query;
    }

    private function paymentQuery(Request $request)
    {
        $query = StudentPayment::query()
            ->where('student_payments.status', 'succeeded')
            ->with(['student.activeClassroomMembership.classroom', 'invoice']);

        if ($request->filled('student_id')) {
            $query->where('student_id', (int) $request->query('student_id'));
        }
        if ($request->filled('invoice_id')) {
            $query->where('invoice_id', (int) $request->query('invoice_id'));
        }
        if ($request->filled('payment_method')) {
            $query->where('payment_method', $request->query('payment_method'));
        }
        if ($request->filled('source')) {
            $query->where('source', $request->query('source'));
        }
        if ($request->filled('academic_year_id')) {
            $query->whereHas('invoice.academicYear', fn ($q) => $q->where('id', (int) $request->query('academic_year_id')));
        }
        if ($request->filled('semester_id')) {
            $query->whereHas('invoice.semester', fn ($q) => $q->where('id', (int) $request->query('semester_id')));
        }
        if ($request->filled('month')) {
            $query->whereMonth('paid_at', $this->monthValue($request->query('month')));
        }
        if ($request->filled('date_from')) {
            $query->whereDate('paid_at', '>=', $request->query('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->whereDate('paid_at', '<=', $request->query('date_to'));
        }
        if ($request->filled('classroom_id')) {
            $query->whereHas('student.activeClassroomMembership', fn ($q) => $q->where('classroom_id', (int) $request->query('classroom_id')));
        }
        if ($request->filled('fee_type_id')) {
            $query->whereHas('invoice.items.feeType', fn ($q) => $q->where('id', (int) $request->query('fee_type_id')));
        }
        if ($request->filled('search')) {
            $search = (string) $request->query('search');
            $query->where(function ($q) use ($search): void {
                $q->where('payment_number', 'like', "%{$search}%")
                    ->orWhereHas('student', fn ($s) => $s->where('full_name', 'like', "%{$search}%"));
            });
        }

        return $query;
    }

    private function monthValue(mixed $month): int
    {
        if (is_string($month) && preg_match('/^(\d{4})-(\d{2})$/', $month, $matches) === 1) {
            return (int) $matches[2];
        }

        return (int) $month;
    }

    private function period(Request $request): array
    {
        $start = $request->filled('date_from') ? $request->query('date_from') : null;
        $end = $request->filled('date_to') ? $request->query('date_to') : null;

        return ['from' => $start, 'to' => $end];
    }
}