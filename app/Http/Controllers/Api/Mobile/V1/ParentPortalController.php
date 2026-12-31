<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Api\Mobile\V1\Concerns\ApiResponse;
use App\Http\Controllers\Api\Mobile\V1\Concerns\Paginates;
use App\Http\Requests\Consultation\SendConsultationMessageRequest;
use App\Http\Requests\Parent\StoreStudentLeaveRequest;
use App\Http\Resources\Mobile\ParentChildResource;
use App\Http\Resources\Mobile\ParentConsultationResource;
use App\Http\Resources\Mobile\ParentInvoiceItemResource;
use App\Http\Resources\Mobile\ParentInvoiceResource;
use App\Http\Resources\Mobile\ParentLeaveResource;
use App\Http\Resources\Mobile\ParentMessageResource;
use App\Http\Resources\Mobile\ParentPaymentResource;
use App\Http\Resources\Mobile\ParentScheduleResource;
use App\Http\Resources\Mobile\StudentAttendanceResource;
use App\Models\Finance\StudentInvoice;
use App\Models\Finance\StudentPayment;
use App\Models\LessonSchedule;
use App\Models\StudentAttendance;
use App\Models\StudentLeaveRequest;
use App\Models\TeacherConsultation;
use App\Services\Academic\LessonScheduleService;
use App\Services\Consultation\ConsultationService;
use App\Services\Finance\PaymentReceiptService;
use App\Services\ParentPortal\GuardianAccessService;
use App\Services\ParentPortal\StudentLeaveService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ParentPortalController extends Controller
{
    use ApiResponse;
    use Paginates;

    public function children(Request $request): JsonResponse
    {
        $access = app(GuardianAccessService::class);
        $guardian = $access->guardian($request->user());

        $query = $guardian->students()
            ->with('activeClassroomMembership.classroom.academicYear')
            ->orderBy('full_name');

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(function ($inner) use ($search) {
                $inner->where('full_name', 'like', "%{$search}%")
                    ->orWhere('nisn', 'like', "%{$search}%");
            });
        }

        if ($request->filled('academic_year_id')) {
            $query->whereHas('activeClassroomMembership.classroom.academicYear', fn ($year) => $year
                ->where('id', (int) $request->query('academic_year_id')));
        }

        $result = $this->paginated($query, $request, ParentChildResource::class, 20);

        return response()->json($this->ok(['children' => $result['data']], 'Daftar anak berhasil diambil.', $result['meta']), 200);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $access = app(GuardianAccessService::class);
        $student = $access->student($request->user(), (int) $id);
        $link = $access->link($request->user(), (int) $id);

        $student->load([
            'activeClassroomMembership.classroom.gradeLevel',
            'activeClassroomMembership.classroom.academicYear',
            'activeClassroomMembership.classroom.homeroomPersonnel.user',
        ]);

        $today = StudentAttendance::query()
            ->where('student_id', $student->id)
            ->whereDate('attendance_date', now('Asia/Jakarta')->toDateString())
            ->first();

        $financeSummary = null;
        if ($link !== null && $link->can_view_finance) {
            $unpaid = StudentInvoice::query()->where('student_id', $student->id)
                ->whereNotIn('status', ['paid', 'cancelled']);
            $financeSummary = [
                'unpaid_count' => (clone $unpaid)->count(),
                'total_outstanding' => (float) (clone $unpaid)->sum('outstanding_amount'),
            ];
        }

        $classroom = $student->activeClassroomMembership?->classroom;

        return response()->json($this->ok([
            'child' => new ParentChildResource($student->setRelation('guardianLink', $link)),
            'classroom' => $classroom === null ? null : [
                'id' => $classroom->id,
                'display_name' => $classroom->display_name,
                'academic_year' => $classroom->academicYear?->name,
                'homeroom_teacher' => $classroom->homeroomPersonnel?->full_name,
            ],
            'today_attendance' => $today === null ? null : new StudentAttendanceResource($today),
            'finance_summary' => $financeSummary,
        ], 'Data anak berhasil diambil.'), 200);
    }

    public function schedule(Request $request, string $id): JsonResponse
    {
        $access = app(GuardianAccessService::class);
        $student = $access->student($request->user(), (int) $id, 'can_view_academic');
        $link = $access->link($request->user(), (int) $id);
        $classroom = $student->activeClassroomMembership?->classroom;

        if ($classroom === null) {
            return response()->json($this->error('Siswa belum memiliki rombel aktif.', 422, [], 'NO_CLASSROOM'), 422);
        }

        $semester = \App\Models\Semester::query()
            ->where('academic_year_id', $classroom->academic_year_id)
            ->where('is_active', true)
            ->first();

        if ($semester === null) {
            return response()->json($this->error('Semester aktif belum diatur untuk tahun ajaran kelas ini.', 422, [], 'NO_ACTIVE_SEMESTER'), 422);
        }

        $currentNext = app(LessonScheduleService::class)->currentAndNext($classroom->id, $semester->id);

        $query = LessonSchedule::query()
            ->with(['subject', 'personnel', 'classroom', 'academicYear', 'semester'])
            ->where('classroom_id', $classroom->id)
            ->where('semester_id', $semester->id)
            ->where('active', true);

        if ($request->filled('day')) {
            $query->where('day_of_week', (int) $request->query('day'));
        }
        if ($request->filled('subject_id')) {
            $query->where('academic_subject_id', (int) $request->query('subject_id'));
        }

        $result = $this->paginated($query, $request, ParentScheduleResource::class, 50);

        return response()->json($this->ok([
            'child' => new ParentChildResource($student->setRelation('guardianLink', $link)),
            'current' => $currentNext['current'] === null ? null : new ParentScheduleResource($currentNext['current']),
            'next' => $currentNext['next'] === null ? null : new ParentScheduleResource($currentNext['next']),
            'today' => ParentScheduleResource::collection($currentNext['timeline']),
            'schedules' => $result['data'],
        ], 'Jadwal anak berhasil diambil.', $result['meta']), 200);
    }

    public function attendances(Request $request, string $id): JsonResponse
    {
        $access = app(GuardianAccessService::class);
        $student = $access->student($request->user(), (int) $id, 'can_view_academic');

        $query = StudentAttendance::query()->where('student_id', $student->id);

        if ($request->filled('date_from')) {
            $query->whereDate('attendance_date', '>=', $request->query('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->whereDate('attendance_date', '<=', $request->query('date_to'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        $summaryQuery = clone $query;
        $summary = [
            'total' => (clone $summaryQuery)->count(),
            'counts' => (clone $summaryQuery)
                ->selectRaw('status, count(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status')
                ->all(),
        ];

        $result = $this->paginated($query, $request, StudentAttendanceResource::class, 20);

        return response()->json($this->ok([
            'attendances' => $result['data'],
            'summary' => $summary,
        ], 'Daftar absensi anak berhasil diambil.', $result['meta']), 200);
    }

    public function storeLeave(StoreStudentLeaveRequest $request, string $id): JsonResponse
    {
        $access = app(GuardianAccessService::class);
        $student = $access->student($request->user(), (int) $id, 'can_request_leave');
        $link = $access->link($request->user(), (int) $id);

        if ($link === null) {
            throw new AuthorizationException('Anda tidak berhak mengajukan izin untuk siswa ini.');
        }

        $validated = $request->validated();
        $overlap = StudentLeaveRequest::query()
            ->where('student_id', $student->id)
            ->whereIn('status', ['pending', 'approved'])
            ->whereDate('start_date', '<=', $validated['end_date'])
            ->whereDate('end_date', '>=', $validated['start_date'])
            ->exists();

        if ($overlap) {
            throw ValidationException::withMessages([
                'start_date' => 'Terdapat pengajuan izin yang berlangsung pada tanggal tersebut.',
            ]);
        }

        $leave = app(StudentLeaveService::class)->submit(
            $access->guardian($request->user()),
            $validated + ['student_id' => $student->id]
        );

        return response()->json($this->ok(new ParentLeaveResource($leave->load('student')), 'Pengajuan izin berhasil dikirim.', [], 201), 201);
    }

    public function leaveRequests(Request $request, string $id): JsonResponse
    {
        $access = app(GuardianAccessService::class);
        $student = $access->student($request->user(), (int) $id);
        $link = $access->link($request->user(), (int) $id);

        if ($link === null) {
            throw new AuthorizationException('Anda tidak berhak mengakses izin siswa ini.');
        }

        $query = StudentLeaveRequest::query()
            ->where('student_id', $student->id)
            ->where('guardian_id', $link->guardian_id);

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('date_from')) {
            $query->whereDate('start_date', '>=', $request->query('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->whereDate('start_date', '<=', $request->query('date_to'));
        }

        $result = $this->paginated($query, $request, ParentLeaveResource::class, 20);

        return response()->json($this->ok(['leave_requests' => $result['data']], 'Daftar pengajuan izin berhasil diambil.', $result['meta']), 200);
    }

    public function invoices(Request $request, string $id): JsonResponse
    {
        $access = app(GuardianAccessService::class);
        $student = $access->student($request->user(), (int) $id, 'can_view_finance');

        $query = StudentInvoice::query()->where('student_id', $student->id);

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('academic_year_id')) {
            $query->where('academic_year_id', $request->integer('academic_year_id'));
        }
        if ($request->filled('semester_id')) {
            $query->where('semester_id', $request->integer('semester_id'));
        }
        if ($request->filled('fee_type_id')) {
            $query->whereHas('items', fn ($q) => $q->where('fee_type_id', $request->integer('fee_type_id')));
        }
        if ($request->filled('month')) {
            $month = (string) $request->query('month');
            $query->whereMonth('billing_month', preg_match('/^(\d{4})-(\d{2})$/', $month, $matches) === 1 ? (int) $matches[2] : (int) $month);
        }
        if ($request->filled('date_from')) {
            $query->whereDate('due_date', '>=', $request->query('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->whereDate('due_date', '<=', $request->query('date_to'));
        }
        if ($request->filled('search')) {
            $search = (string) $request->query('search');
            $query->where(function ($q) use ($search): void {
                $q->where('invoice_number', 'like', "%{$search}%")
                    ->orWhereHas('student', fn ($s) => $s->where(fn ($x) => $x->where('full_name', 'like', "%{$search}%")->orWhere('nisn', 'like', "%{$search}%")->orWhere('nisn', 'like', "%{$search}%")));
            });
        }

        $query->latest('issue_date')->latest('due_date');

        $result = $this->paginated($query, $request, ParentInvoiceResource::class, 20);

        return response()->json($this->ok(['invoices' => $result['data']], 'Daftar tagihan berhasil diambil.', $result['meta']), 200);
    }

    public function showInvoice(Request $request, string $id, string $invoiceId): JsonResponse
    {
        $access = app(GuardianAccessService::class);
        $student = $access->student($request->user(), (int) $id, 'can_view_finance');

        $invoice = StudentInvoice::query()
            ->where('student_id', $student->id)
            ->with(['items.feeType', 'academicYear', 'semester'])
            ->find($invoiceId);

        if ($invoice === null) {
            return response()->json($this->error('Tagihan tidak ditemukan.', 404), 404);
        }

        return response()->json($this->ok([
            'invoice' => new ParentInvoiceResource($invoice),
            'items' => ParentInvoiceItemResource::collection($invoice->items),
        ], 'Detail tagihan berhasil diambil.'), 200);
    }

    public function payments(Request $request, string $id): JsonResponse
    {
        $access = app(GuardianAccessService::class);
        $student = $access->student($request->user(), (int) $id, 'can_view_finance');

        $query = StudentPayment::query()->where('student_id', $student->id);

        if ($request->filled('payment_method')) {
            $query->where('payment_method', $request->query('payment_method'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('academic_year_id')) {
            $query->whereHas('invoice.academicYear', fn ($q) => $q->where('id', $request->integer('academic_year_id')));
        }
        if ($request->filled('semester_id')) {
            $query->whereHas('invoice.semester', fn ($q) => $q->where('id', $request->integer('semester_id')));
        }
        if ($request->filled('month')) {
            $month = (string) $request->query('month');
            $query->whereMonth('paid_at', preg_match('/^(\d{4})-(\d{2})$/', $month, $matches) === 1 ? (int) $matches[2] : (int) $month);
        }
        if ($request->filled('date_from')) {
            $query->whereDate('paid_at', '>=', $request->query('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->whereDate('paid_at', '<=', $request->query('date_to'));
        }
        if ($request->filled('search')) {
            $search = (string) $request->query('search');
            $query->where(function ($q) use ($search): void {
                $q->where('payment_number', 'like', "%{$search}%")
                    ->orWhereHas('invoice', fn ($i) => $i->where('invoice_number', 'like', "%{$search}%"))
                    ->orWhereHas('student', fn ($s) => $s->where('full_name', 'like', "%{$search}%"));
            });
        }

        $query->latest('paid_at');

        $result = $this->paginated($query, $request, ParentPaymentResource::class, 20);

        return response()->json($this->ok(['payments' => $result['data']], 'Daftar pembayaran berhasil diambil.', $result['meta']), 200);
    }

    public function receipt(Request $request, string $id, string $paymentId)
    {
        $access = app(GuardianAccessService::class);
        $student = $access->student($request->user(), (int) $id, 'can_view_finance');

        $payment = StudentPayment::query()->where('student_id', $student->id)->find($paymentId);

        if ($payment === null) {
            return response()->json($this->error('Pembayaran tidak ditemukan.', 404), 404);
        }

        $service = app(PaymentReceiptService::class);
        $payment = $service->ensureReceipt($payment);

        return response($service->pdf($payment), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$service->filename($payment).'"',
        ]);
    }

    public function consultation(Request $request, string $id): JsonResponse
    {
        $access = app(GuardianAccessService::class);
        $student = $access->student($request->user(), (int) $id, 'can_view_academic');
        $classroom = $student->activeClassroomMembership?->classroom;

        if ($classroom === null) {
            return response()->json($this->error('Siswa belum memiliki rombel aktif.', 422, [], 'NO_CLASSROOM'), 422);
        }

        $consultation = TeacherConsultation::query()
            ->where('guardian_id', $access->guardian($request->user())->id)
            ->where('student_id', $student->id)
            ->where('classroom_id', $classroom->id)
            ->first();

        if ($consultation === null) {
            return response()->json($this->ok([
                'consultation' => null,
                'messages' => [],
            ], 'Belum ada konsultasi untuk siswa ini.'), 200);
        }

        $this->authorize('view', $consultation);

        $unread = $consultation->messages()
            ->where('sender_user_id', '!=', $request->user()->id)
            ->whereNull('read_at')
            ->count();

        $consultation->setAttribute('unread_count', $unread);
        app(ConsultationService::class)->markMessagesRead($consultation, $request->user());

        $after = max(0, (int) $request->query('after', 0));
        $messages = $consultation->messages()
            ->with('sender')
            ->where('id', '>', $after)
            ->orderBy('id')
            ->limit(100)
            ->get();

        return response()->json($this->ok([
            'consultation' => new ParentConsultationResource($consultation),
            'messages' => ParentMessageResource::collection($messages),
        ], 'Riwayat konsultasi berhasil diambil.'), 200);
    }

    public function storeConsultation(SendConsultationMessageRequest $request, string $id): JsonResponse
    {
        $access = app(GuardianAccessService::class);
        $student = $access->student($request->user(), (int) $id, 'can_view_academic');
        $classroom = $student->activeClassroomMembership?->classroom;

        if ($classroom === null) {
            return response()->json($this->error('Siswa belum memiliki rombel aktif.', 422, [], 'NO_CLASSROOM'), 422);
        }

        $service = app(ConsultationService::class);
        $consultation = $service->conversationForGuardian($request->user(), $student);
        $this->authorize('reply', $consultation);

        $body = trim($request->validated('message'));
        $last = $consultation->messages()->where('sender_user_id', $request->user()->id)->latest('id')->first();

        if ($last !== null && $last->body === $body && $last->created_at->gte(now()->subMinutes(2))) {
            $consultation->load('student', 'classroom', 'teacher');

            return response()->json($this->ok([
                'message' => new ParentMessageResource($last),
                'consultation' => new ParentConsultationResource($consultation),
                'duplicated' => true,
            ], 'Pesan telah terkirim.', [], 200), 200);
        }

        $message = $service->send($consultation, $request->user(), $body);
        $consultation->load('student', 'classroom', 'teacher');

        return response()->json($this->ok([
            'message' => new ParentMessageResource($message->load('sender')),
            'consultation' => new ParentConsultationResource($consultation),
        ], 'Pesan telah dikirim kepada wali kelas.', [], 201), 201);
    }
}
