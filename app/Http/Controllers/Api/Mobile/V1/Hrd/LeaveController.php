<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1\Hrd;

use App\Http\Controllers\Api\Mobile\V1\Concerns\Paginates;
use App\Http\Requests\Hrd\HrDecisionRequest;
use App\Http\Requests\Hrd\StoreLeaveRequest;
use App\Http\Resources\Mobile\PersonnelLeaveResource;
use App\Models\PersonnelLeaveRequest;
use App\Services\Hrd\LeaveService;
use App\Services\Personnel\ResolvePersonnelAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class LeaveController
{
    use Paginates;

    public function index(Request $request): JsonResponse
    {
        abort_unless(
            $request->user()?->can('personnel-leave.view') === true || $request->user()?->can('personnel-leave.view-all') === true,
            403,
            'Anda tidak memiliki izin melihat pengajuan izin/cuti.'
        );

        $query = PersonnelLeaveRequest::query()->with(['personnel:id,full_name', 'approver:id,name']);
        if ($request->user()?->can('personnel-leave.view-all') !== true) {
            $query->where('personnel_id', $this->personnel($request)->id);
        }
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('leave_type')) {
            $query->where('leave_type', $request->query('leave_type'));
        }
        if ($request->filled('date_from')) {
            $query->whereDate('start_date', '>=', $request->query('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->whereDate('end_date', '<=', $request->query('date_to'));
        }

        return response()->json($this->paginated($query->latest('start_date'), $request, PersonnelLeaveResource::class));
    }

    public function store(StoreLeaveRequest $request): JsonResponse
    {
        $personnel = app(ResolvePersonnelAccount::class)->handle($request->user());
        abort_if($personnel === null, 403, 'Akun belum terhubung dengan data personalia aktif.');

        $data = $request->validated();
        $overlap = $personnel->leaveRequests()
            ->whereIn('status', ['pending', 'approved'])
            ->where('start_date', '<=', $data['end_date'])
            ->where('end_date', '>=', $data['start_date'])
            ->exists();
        if ($overlap) {
            throw ValidationException::withMessages(['start_date' => 'Rentang tanggal bertumpang tindih dengan pengajuan lain.']);
        }

        $attachment = $request->file('attachment');
        $path = $attachment?->store('hrd/leave-attachments', 'local');

        $leave = $personnel->leaveRequests()->create([
            ...collect($data)->except('attachment')->all(),
            'attachment_path' => $path,
            'status' => 'pending',
        ]);
        activity('hrd')->causedBy($request->user())->performedOn($leave)->log('Pegawai mengajukan izin/cuti melalui mobile.');

        return response()->json([
            'data' => new PersonnelLeaveResource($leave->load('personnel:id,full_name', 'approver:id,name')),
            'message' => 'Pengajuan izin/cuti berhasil dikirim.',
        ], 201);
    }

    public function show(Request $request, PersonnelLeaveRequest $leave): JsonResponse
    {
        abort_unless(
            $request->user()?->can('personnel-leave.view') === true || $request->user()?->can('personnel-leave.view-all') === true,
            403,
            'Anda tidak memiliki izin melihat pengajuan izin/cuti.'
        );
        if ($request->user()?->can('personnel-leave.view-all') !== true && $leave->personnel_id !== $this->personnel($request)->id) {
            abort(404);
        }

        return response()->json([
            'data' => new PersonnelLeaveResource($leave->load('personnel:id,full_name', 'approver:id,name')),
            'message' => 'Detail pengajuan dimuat.',
        ]);
    }

    public function approve(PersonnelLeaveRequest $leave, Request $request, LeaveService $service): JsonResponse
    {
        abort_unless($request->user()?->can('personnel-leave.approve') === true, 403, 'Anda tidak memiliki izin memutuskan izin/cuti.');
        $service->approve($leave, $request->user());

        return response()->json(['message' => 'Pengajuan disetujui dan absensi disinkronkan.']);
    }

    public function reject(PersonnelLeaveRequest $leave, HrDecisionRequest $request): JsonResponse
    {
        abort_unless($request->user()?->can('personnel-leave.approve') === true, 403, 'Anda tidak memiliki izin memutuskan izin/cuti.');
        if (! $request->filled('rejection_note')) {
            throw ValidationException::withMessages(['rejection_note' => 'Alasan penolakan wajib diisi.']);
        }
        if ($leave->status !== 'pending') {
            throw ValidationException::withMessages(['status' => 'Pengajuan sudah diputuskan.']);
        }
        $leave->update([
            'status' => 'rejected',
            'rejection_note' => $request->string('rejection_note')->toString(),
            'rejected_by' => $request->user()->id,
            'rejected_at' => now(),
        ]);
        activity('hrd')->causedBy($request->user())->performedOn($leave)->log('HRD menolak izin/cuti melalui mobile.');

        return response()->json(['message' => 'Pengajuan ditolak.']);
    }

    public function cancel(PersonnelLeaveRequest $leave, Request $request): JsonResponse
    {
        $self = app(ResolvePersonnelAccount::class)->handle($request->user());
        abort_if($self === null || $leave->personnel_id !== $self->id || $leave->status !== 'pending', 403, 'Pengajuan hanya dapat dibatalkan oleh pemiliknya saat masih pending.');

        $leave->update(['status' => 'cancelled']);
        activity('hrd')->causedBy($request->user())->performedOn($leave)->log('Pegawai membatalkan pengajuan izin/cuti.');

        return response()->json(['message' => 'Pengajuan dibatalkan.']);
    }
}
