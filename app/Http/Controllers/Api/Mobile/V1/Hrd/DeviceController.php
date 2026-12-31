<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1\Hrd;

use App\Http\Controllers\Api\Mobile\V1\Concerns\Paginates;
use App\Http\Requests\Hrd\StoreAttendanceDeviceRequest;
use App\Http\Resources\Mobile\AttendanceDeviceResource;
use App\Models\Personnel;
use App\Models\PersonnelAttendanceDevice;
use App\Services\Hrd\AttendanceDeviceService;
use App\Services\Personnel\ResolvePersonnelAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class DeviceController
{
    use Paginates;

    public function index(Request $request): JsonResponse
    {
        abort_unless(
            $request->user()?->can('personnel-attendance.manage-devices') === true
                || $request->user()?->can('personnel-attendance.register-device') === true,
            403,
            'Anda tidak memiliki izin melihat perangkat absensi.'
        );

        $query = PersonnelAttendanceDevice::query()->with(['personnel:id,full_name', 'trustedBy:id,name']);
        if ($request->user()?->can('personnel-attendance.manage-devices') !== true) {
            $query->where('personnel_id', $this->personnel($request)->id);
        }
        if ($request->filled('status')) {
            match ($request->query('status')) {
                'trusted' => $query->where('is_trusted', true)->whereNull('revoked_at'),
                'pending' => $query->where('is_trusted', false)->whereNull('revoked_at'),
                'revoked' => $query->whereNotNull('revoked_at'),
                default => null,
            };
        }
        if ($search = trim((string) $request->query('search', ''))) {
            $query->whereHas('personnel', fn ($builder) => $builder->where('full_name', 'like', "%{$search}%"));
        }

        return response()->json($this->paginated($query->latest('last_seen_at'), $request, AttendanceDeviceResource::class));
    }

    public function mine(Request $request): JsonResponse
    {
        $personnel = $this->personnel($request);
        $query = PersonnelAttendanceDevice::query()
            ->where('personnel_id', $personnel->id)
            ->with(['personnel:id,full_name', 'trustedBy:id,name']);

        return response()->json($this->paginated($query->latest('last_seen_at'), $request, AttendanceDeviceResource::class));
    }

    public function store(StoreAttendanceDeviceRequest $request, AttendanceDeviceService $service): JsonResponse
    {
        $device = $service->register($this->personnel($request), $request->validated(), $request->user());

        return response()->json([
            'data' => new AttendanceDeviceResource($device->load('personnel:id,full_name', 'trustedBy:id,name')),
            'message' => 'Perangkat absensi berhasil diajukan untuk validasi.',
        ], 201);
    }

    public function approve(PersonnelAttendanceDevice $device, AttendanceDeviceService $service, Request $request): JsonResponse
    {
        abort_unless($request->user()?->can('personnel-attendance.manage-devices') === true, 403, 'Anda tidak memiliki izin memvalidasi perangkat.');
        $service->approve($device, $request->user());

        return response()->json(['message' => 'Perangkat absensi berhasil disetujui.']);
    }

    public function revoke(PersonnelAttendanceDevice $device, AttendanceDeviceService $service, Request $request): JsonResponse
    {
        abort_unless($request->user()?->can('personnel-attendance.manage-devices') === true, 403, 'Anda tidak memiliki izin mencabut perangkat.');
        $service->revoke($device, $request->user());

        return response()->json(['message' => 'Perangkat absensi berhasil dicabut.']);
    }

    private function personnel(Request $request): Personnel
    {
        $personnel = app(ResolvePersonnelAccount::class)->handle($request->user());
        abort_if($personnel === null, 403, 'Akun belum terhubung dengan data personalia aktif.');

        return $personnel;
    }
}
