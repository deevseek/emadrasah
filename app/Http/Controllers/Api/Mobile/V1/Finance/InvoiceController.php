<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1\Finance;

use App\Http\Controllers\Api\Mobile\V1\Concerns\Paginates;
use App\Http\Resources\Mobile\InvoiceResource;
use App\Models\Finance\StudentInvoice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class InvoiceController
{
    use Paginates;

    public function index(Request $request): JsonResponse
    {
        $query = StudentInvoice::query()
            ->with(['student.activeClassroomMembership.classroom', 'items.feeType']);

        foreach (['academic_year_id', 'semester_id', 'student_id'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, $request->integer($field));
            }
        }
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('month')) {
            $month = (string) $request->query('month');
            $query->whereMonth('billing_month', preg_match('/^(\d{4})-(\d{2})$/', $month, $matches) === 1 ? (int) $matches[2] : (int) $month);
        }
        if ($request->filled('fee_type_id')) {
            $query->whereHas('items', fn ($q) => $q->where('fee_type_id', $request->integer('fee_type_id')));
        }
        if ($request->filled('classroom_id')) {
            $query->whereHas('student.activeClassroomMembership', fn ($q) => $q->where('classroom_id', $request->integer('classroom_id')));
        }
        if ($request->filled('search')) {
            $search = (string) $request->query('search');
            $query->whereHas('student', fn ($q) => $q->where(fn ($s) => $s->where('full_name', 'like', "%{$search}%")));
        }
        if ($request->filled('date_from')) {
            $query->whereDate('issue_date', '>=', $request->query('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->whereDate('issue_date', '<=', $request->query('date_to'));
        }

        $sort = in_array($request->query('sort'), ['issue_date', 'due_date', 'billing_month', 'total', 'invoice_number'], true)
            ? (string) $request->query('sort')
            : 'issue_date';
        $direction = $request->query('direction') === 'desc' ? 'desc' : 'asc';

        return response()->json($this->paginated($query->orderBy($sort, $direction), $request, InvoiceResource::class));
    }

    public function show(StudentInvoice $invoice): JsonResponse
    {
        $invoice->load([
            'student.activeClassroomMembership.classroom',
            'items.feeType',
            'academicYear',
            'semester',
            'payments.creator',
        ]);

        return response()->json([
            'data' => new InvoiceResource($invoice),
            'message' => 'Detail tagihan dimuat.',
        ]);
    }
}