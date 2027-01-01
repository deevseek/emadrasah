<?php

declare(strict_types=1);

namespace Tests\Feature\Mobile;

use App\Models\ApplicationSetting;
use App\Services\Settings\ApplicationSettingService;
use App\Models\Personnel;
use App\Models\PersonnelAttendance;
use App\Models\PersonnelAttendanceDevice;
use App\Models\PersonnelCashAdvance;
use App\Models\PersonnelLeaveRequest;
use App\Models\PersonnelPayroll;
use App\Models\PayrollPaymentBatch;
use App\Models\User;
use App\Models\PersonnelBankAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class HrdMobileTest extends TestCase
{
    use RefreshDatabase;

    private function userWithPermissions(array $permissions): User
    {
        $user = User::factory()->create(['password' => bcrypt('password123')]);
        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        $user->givePermissionTo($permissions);

        return $user;
    }

    private function personnel(User $user, string $name, array $attributes = []): Personnel
    {
        $personnel = Personnel::create(array_merge([
            'full_name' => $name,
            'gender' => 'male',
            'employment_status' => 'pegawai',
            'foundation_employee_number' => 'FN-'.Str::upper(Str::random(8)),
            'nip' => '1970010110000'.Str::random(4),
            'position' => 'Guru',
            'base_salary' => 5000000,
            'default_shift_number' => 1,
            'payroll_enabled' => true,
            'is_active' => true,
            'user_id' => $user->id,
            'email' => $attributes['email'] ?? null,
        ], $attributes));

        return $personnel;
    }

    /**
     * @return array{0: User, 1: Personnel}
     */
    private function employee(string $name, array $permissions = []): array
    {
        $user = $this->userWithPermissions($permissions);

        return [$user, $this->personnel($user, $name)];
    }

    private function hrd(array $permissions): User
    {
        return $this->userWithPermissions($permissions);
    }

    private function device(Personnel $personnel, User $hrd, bool $trusted = true, ?string $uuid = null): array
    {
        $uuid ??= (string) Str::uuid();
        $device = PersonnelAttendanceDevice::create([
            'personnel_id' => $personnel->id,
            'device_uuid_hash' => hash('sha256', strtolower($uuid)),
            'device_name' => 'HP Pegawai',
            'browser' => 'Flutter',
            'platform' => 'android',
            'first_seen_at' => now(),
            'last_seen_at' => now(),
            'is_trusted' => $trusted,
            'trusted_at' => $trusted ? now() : null,
            'trusted_by' => $trusted ? $hrd->id : null,
        ]);

        return ['uuid' => $uuid, 'device' => $device];
    }

    private function attendance(Personnel $personnel, string $date, string $status = 'present', ?string $checkIn = '07:01:00', ?string $checkOut = '15:00:00'): PersonnelAttendance
    {
        return PersonnelAttendance::create([
            'personnel_id' => $personnel->id,
            'attendance_date' => $date,
            'shift_number' => 1,
            'check_in_time' => $checkIn,
            'check_out_time' => $checkOut,
            'status' => $status,
            'method' => 'self',
            'late_minutes' => 0,
            'overtime_minutes' => 0,
        ]);
    }

    private function leave(Personnel $personnel, string $start, string $end, string $type = 'sick', string $status = 'pending'): PersonnelLeaveRequest
    {
        return PersonnelLeaveRequest::create([
            'personnel_id' => $personnel->id,
            'leave_type' => $type,
            'start_date' => $start,
            'end_date' => $end,
            'reason' => 'Keperluan pribadi',
            'status' => $status,
        ]);
    }

    private function payroll(Personnel $personnel, User $actor, string $status = 'processed'): PersonnelPayroll
    {
        return PersonnelPayroll::create([
            'personnel_id' => $personnel->id,
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-30',
            'pay_date' => '2026-12-05',
            'monthly_salary' => 5000000,
            'base_salary' => 5000000,
            'attendance_days' => 0,
            'daily_salary' => 0,
            'calculation_method' => 'monthly',
            'attendance_summary' => [],
            'allowance' => 0,
            'deduction' => 0,
            'late_deduction' => 0,
            'cash_advance_deduction' => 0,
            'total' => 5000000,
            'status' => $status,
            'created_by' => $actor->id,
        ]);
    }

    private function bankAccount(Personnel $personnel): PersonnelBankAccount
    {
        return PersonnelBankAccount::create([
            'personnel_id' => $personnel->id,
            'bank_code' => 'BRIN',
            'bank_name' => 'Bank BRI',
            'account_number' => '1234567890',
            'account_holder_name' => $personnel->full_name,
            'is_primary' => true,
        ]);
    }

    private function setSettings(array $values): void
    {
        foreach ($values as $key => $value) {
            $type = match (true) {
                is_bool($value) => 'boolean',
                is_int($value) => 'integer',
                default => 'string',
            };
            ApplicationSetting::updateOrCreate(['key' => $key], [
                'value' => is_bool($value) ? ($value ? '1' : '0') : (string) $value,
                'type' => $type,
                'group' => 'hrd',
            ]);
        }
        app(ApplicationSettingService::class)->refresh();
    }

    private function challenge(Personnel $personnel, string $action, string $deviceUuid): array
    {
        $user = User::findOrFail($personnel->user_id);

        return $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/mobile/hrd/attendance/challenge', [
                'action' => $action,
                'device_uuid' => $deviceUuid,
            ])
            ->assertOk()
            ->json('data');
    }

    public function test_personnel_list_search_pagination_masking_and_self_access(): void
    {
        $hr = $this->hrd(['personnel.view']);
        [$employeeA, $personnelA] = $this->employee('Guru A', ['personnel-attendance.check']);
        $this->employee('Guru B');
        $this->employee('Guru C');

        $this->actingAs($hr, 'sanctum')
            ->getJson('/api/v1/mobile/hrd/personnel?per_page=2&search=Guru')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 3)
            ->assertJsonCount(2, 'data')
            ->assertJsonMissingPath('data.0.nip')
            ->assertJsonMissingPath('data.0.phone');

        $this->actingAs($hr, 'sanctum')
            ->getJson('/api/v1/mobile/hrd/personnel/'.$personnelA->id)
            ->assertOk()
            ->assertJsonMissingPath('data.nip')
            ->assertJsonMissingPath('data.phone');

        $this->actingAs($employeeA, 'sanctum')
            ->getJson('/api/v1/mobile/hrd/personnel')
            ->assertForbidden();

        $this->actingAs($employeeA, 'sanctum')
            ->getJson('/api/v1/mobile/hrd/personnel/me')
            ->assertOk()
            ->assertJsonPath('data.full_name', 'Guru A');

        $this->actingAs($employeeA, 'sanctum')
            ->getJson('/api/v1/mobile/hrd/personnel/'.$this->employee('Guru B')[1]->id)
            ->assertForbidden();
    }

    public function test_personnel_sensitive_fields_require_permission(): void
    {
        $hr = $this->hrd(['personnel.view', 'personnel.view-sensitive']);
        $employee = $this->employee('Guru Rahmat');
        $personnel = $employee[1];

        $this->actingAs($hr, 'sanctum')
            ->getJson('/api/v1/mobile/hrd/personnel/'.$personnel->id)
            ->assertOk()
            ->assertJsonPath('data.nip', $personnel->nip)
            ->assertJsonPath('data.phone', $personnel->phone);
    }

    public function test_attendance_list_filter_pagination_and_isolation(): void
    {
        $hr = $this->hrd(['personnel-attendance.view-all']);
        [$employee, $employeePersonnel] = $this->employee('Pegawai A', ['personnel-attendance.view']);
        [$other, $otherPersonnel] = $this->employee('Pegawai B');

        $this->attendance($employeePersonnel, '2026-11-01', 'hadir');
        $this->attendance($employeePersonnel, '2026-11-02', 'hadir');
        $this->attendance($employeePersonnel, '2026-11-03', 'sakit', null, null);
        $this->attendance($otherPersonnel, '2026-11-01', 'hadir');
        $this->attendance($otherPersonnel, '2026-11-02', 'terlambat');

        $this->actingAs($employee, 'sanctum')
            ->getJson('/api/v1/mobile/hrd/attendance?per_page=2&status=hadir')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 2)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.status', 'hadir');

        $this->actingAs($employee, 'sanctum')
            ->getJson('/api/v1/mobile/hrd/attendance/'.$this->attendance($otherPersonnel, '2026-11-03', 'alpha', null, null)->id)
            ->assertNotFound();

        $this->actingAs($hr, 'sanctum')
            ->getJson('/api/v1/mobile/hrd/attendance')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 6);
    }

    public function test_attendance_checkin_checkout_replay_and_duplicate_prevention(): void
    {
        $hr = $this->hrd(['personnel-attendance.manage-devices']);
        [$employee, $personnel] = $this->employee('Pegawai Absensi', ['personnel-attendance.check']);
        $this->setSettings([
            'hrd_attendance_location_enabled' => false,
            'hrd_attendance_new_device_requires_approval' => false,
            'hrd_shift_1_start' => now()->addMinutes(10)->format('H:i'),
            'hrd_shift_1_end' => now()->addHours(3)->format('H:i'),
            'hrd_early_checkin_minutes' => 120,
            'hrd_max_late_checkin_minutes' => 1440,
            'hrd_min_checkout_hours' => 0,
        ]);
        $device = $this->device($personnel, $hr, true);

        $challenge = $this->challenge($personnel, 'check_in', $device['uuid']);
        $payload = [
            'challenge_id' => $challenge['id'],
            'nonce' => $challenge['nonce'],
            'device_uuid' => $device['uuid'],
        ];

        $this->actingAs($employee, 'sanctum')
            ->postJson('/api/v1/mobile/hrd/attendance/check-in', $payload)
            ->assertOk()
            ->assertJsonPath('data.attendance.status', 'hadir');

        $this->actingAs($employee, 'sanctum')
            ->postJson('/api/v1/mobile/hrd/attendance/check-in', $payload)
            ->assertStatus(409);

        $challengeTwo = $this->challenge($personnel, 'check_in', $device['uuid']);
        $this->actingAs($employee, 'sanctum')
            ->postJson('/api/v1/mobile/hrd/attendance/check-in', [
                'challenge_id' => $challengeTwo['id'],
                'nonce' => $challengeTwo['nonce'],
                'device_uuid' => $device['uuid'],
            ])
            ->assertStatus(409);

        $checkOutChallenge = $this->challenge($personnel, 'check_out', $device['uuid']);
        $this->actingAs($employee, 'sanctum')
            ->postJson('/api/v1/mobile/hrd/attendance/check-out', [
                'challenge_id' => $checkOutChallenge['id'],
                'nonce' => $checkOutChallenge['nonce'],
                'device_uuid' => $device['uuid'],
            ])
            ->assertOk()
            ->assertJsonPath('data.attendance.check_out_time', fn ($value) => is_string($value) && $value !== '');

        $this->actingAs($employee, 'sanctum')
            ->postJson('/api/v1/mobile/hrd/attendance/check-out', [
                'challenge_id' => $checkOutChallenge['id'],
                'nonce' => $checkOutChallenge['nonce'],
                'device_uuid' => $device['uuid'],
            ])
            ->assertStatus(409);
    }

    public function test_device_registration_is_idempotent_and_requires_approval_before_checkin(): void
    {
        $hr = $this->hrd(['personnel-attendance.manage-devices']);
        [$employee, $personnel] = $this->employee('Pegawai Perangkat', ['personnel-attendance.check', 'personnel-attendance.register-device']);
        $uuid = (string) Str::uuid();
        $payload = ['device_uuid' => $uuid, 'device_name' => 'HP Android'];

        $first = $this->actingAs($employee, 'sanctum')
            ->postJson('/api/v1/mobile/hrd/attendance-devices', $payload)
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending');

        $this->actingAs($employee, 'sanctum')
            ->postJson('/api/v1/mobile/hrd/attendance-devices', $payload)
            ->assertCreated()
            ->assertJsonPath('data.id', $first->json('data.id'));

        $this->assertSame(1, PersonnelAttendanceDevice::where('personnel_id', $personnel->id)->count());

        $this->actingAs($employee, 'sanctum')
            ->postJson('/api/v1/mobile/hrd/attendance/challenge', [
                'action' => 'check_in',
                'device_uuid' => $uuid,
            ])
            ->assertForbidden();

        $this->actingAs($hr, 'sanctum')
            ->patchJson('/api/v1/mobile/hrd/attendance-devices/'.$first->json('data.id').'/approve')
            ->assertOk();

        $this->setSettings([
            'hrd_attendance_location_enabled' => false,
            'hrd_shift_1_start' => now()->addMinutes(10)->format('H:i'),
            'hrd_shift_1_end' => now()->addHours(3)->format('H:i'),
            'hrd_early_checkin_minutes' => 120,
            'hrd_max_late_checkin_minutes' => 1440,
            'hrd_min_checkout_hours' => 0,
        ]);
        $this->assertFalse(app(ApplicationSettingService::class)->get('hrd_attendance_location_enabled'));

        $challenge = $this->challenge($personnel, 'check_in', $uuid);
        $this->actingAs($employee, 'sanctum')
            ->postJson('/api/v1/mobile/hrd/attendance/check-in', [
                'challenge_id' => $challenge['id'],
                'nonce' => $challenge['nonce'],
                'device_uuid' => $uuid,
            ])
            ->assertOk()
            ->assertJsonPath('data.attendance.status', 'hadir');

        $this->actingAs($employee, 'sanctum')
            ->getJson('/api/v1/mobile/hrd/attendance-devices/mine')
            ->assertOk()
            ->assertJsonPath('data.0.status', 'trusted');
    }

    public function test_leave_create_overlap_approve_sync_attendance_and_cancel(): void
    {
        [$employee, $personnel] = $this->employee('Pegawai Izin', ['personnel-leave.request', 'personnel-leave.view']);
        $hr = $this->hrd(['personnel-leave.approve', 'personnel-leave.view-all']);

        $this->actingAs($employee, 'sanctum')
            ->postJson('/api/v1/mobile/hrd/leave', [
                'start_date' => '2026-11-10',
                'end_date' => '2026-11-12',
                'leave_type' => 'sick',
                'reason' => 'Demam',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending');

        $this->actingAs($employee, 'sanctum')
            ->postJson('/api/v1/mobile/hrd/leave', [
                'start_date' => '2026-11-11',
                'end_date' => '2026-11-13',
                'leave_type' => 'permission',
                'reason' => 'Tumpang tindih',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('start_date');

        $this->actingAs($hr, 'sanctum')
            ->postJson('/api/v1/mobile/hrd/leave/'.PersonnelLeaveRequest::firstWhere('personnel_id', $personnel->id)->id.'/approve')
            ->assertOk();

        $this->assertSame(3, PersonnelAttendance::where('personnel_id', $personnel->id)
            ->whereDate('attendance_date', '>=', '2026-11-10')
            ->whereDate('attendance_date', '<=', '2026-11-12')
            ->where('status', 'sakit')
            ->count());

        $this->actingAs($employee, 'sanctum')
            ->postJson('/api/v1/mobile/hrd/leave', [
                'start_date' => '2026-11-20',
                'end_date' => '2026-11-21',
                'leave_type' => 'permission',
                'reason' => 'Keperluan keluarga',
            ])
            ->assertCreated();

        $pending = PersonnelLeaveRequest::where('personnel_id', $personnel->id)->where('status', 'pending')->latest('id')->firstOrFail();
        $this->actingAs($employee, 'sanctum')
            ->postJson('/api/v1/mobile/hrd/leave/'.$pending->id.'/cancel')
            ->assertOk();

        $this->assertSame('cancelled', $pending->fresh()->status);
    }

    public function test_payroll_create_duplicate_maker_checker_and_execute(): void
    {
        $maker = $this->hrd(['personnel-payroll.create', 'personnel-payroll.approve', 'personnel-payroll.disburse', 'personnel-payroll.view']);
        $checker = $this->hrd(['personnel-payroll.approve', 'personnel-payroll.disburse', 'personnel-payroll.view']);
        [$employee, $personnel] = $this->employee('Pegawai Gaji');

        $payload = [
            'personnel_id' => $personnel->id,
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-30',
            'pay_date' => '2026-12-05',
        ];

        $created = $this->actingAs($maker, 'sanctum')
            ->postJson('/api/v1/mobile/hrd/payroll', $payload)
            ->assertCreated()
            ->assertJsonPath('data.status', 'processed');

        $this->actingAs($maker, 'sanctum')
            ->postJson('/api/v1/mobile/hrd/payroll', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('period_start');

        $this->assertSame(1, PersonnelPayroll::where('personnel_id', $personnel->id)->count());

        $this->bankAccount($personnel);

        $batch = $this->actingAs($maker, 'sanctum')
            ->postJson('/api/v1/mobile/hrd/payroll/batches', ['payroll_ids' => [$created->json('data.id')]])
            ->assertCreated()
            ->assertJsonPath('data.status', 'awaiting_approval');

        $this->actingAs($maker, 'sanctum')
            ->postJson('/api/v1/mobile/hrd/payroll/batches/'.$batch->json('data.id').'/approve')
            ->assertForbidden();

        $this->actingAs($checker, 'sanctum')
            ->postJson('/api/v1/mobile/hrd/payroll/batches/'.$batch->json('data.id').'/approve')
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->actingAs($checker, 'sanctum')
            ->postJson('/api/v1/mobile/hrd/payroll/batches/'.$batch->json('data.id').'/execute')
            ->assertOk()
            ->assertJsonPath('data.status', 'processing');

        $this->actingAs($checker, 'sanctum')
            ->getJson('/api/v1/mobile/hrd/payroll/batches/'.$batch->json('data.id'))
            ->assertOk()
            ->assertJsonMissingPath('data.disbursements.0.bank_account_snapshot');
    }

    public function test_payroll_view_own_scope(): void
    {
        $hr = $this->hrd(['personnel-payroll.view']);
        [$employee, $personnel] = $this->employee('Pegawai Slip', ['personnel-payroll.view-own']);
        $other = $this->employee('Pegawai Lain');

        $own = $this->payroll($personnel, $hr);
        $otherPayroll = $this->payroll($other[1], $hr);

        $this->actingAs($employee, 'sanctum')
            ->getJson('/api/v1/mobile/hrd/payroll')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 1)
            ->assertJsonPath('data.0.id', $own->id);

        $this->actingAs($employee, 'sanctum')
            ->getJson('/api/v1/mobile/hrd/payroll/'.$otherPayroll->id)
            ->assertNotFound();
    }

    public function test_cash_advance_idempotent_approve_disburse_and_payment(): void
    {
        $hr = $this->hrd([
            'personnel-cash-advance.approve',
            'personnel-cash-advance.disburse',
            'personnel-cash-advance.payment',
            'personnel-cash-advance.view',
        ]);
        [$employee, $personnel] = $this->employee('Pegawai Kasbon', [
            'personnel-cash-advance.request',
            'personnel-cash-advance.view-own',
        ]);
        $key = (string) Str::uuid();
        $payload = [
            'amount' => 500000,
            'installment_amount' => 100000,
            'reason' => 'Keperluan keluarga',
            'note' => 'Beli kebutuhan',
        ];

        $first = $this->actingAs($employee, 'sanctum')
            ->withHeader('Idempotency-Key', $key)
            ->postJson('/api/v1/mobile/hrd/cash-advance', $payload)
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending');

        $this->actingAs($employee, 'sanctum')
            ->withHeader('Idempotency-Key', $key)
            ->postJson('/api/v1/mobile/hrd/cash-advance', $payload)
            ->assertOk()
            ->assertJsonPath('data.id', $first->json('data.id'))
            ->assertJsonPath('meta.idempotent_replay', true);

        $this->assertSame(1, PersonnelCashAdvance::where('personnel_id', $personnel->id)->count());

        $this->actingAs($employee, 'sanctum')
            ->postJson('/api/v1/mobile/hrd/cash-advance/'.$first->json('data.id').'/approve')
            ->assertForbidden();

        $this->actingAs($hr, 'sanctum')
            ->postJson('/api/v1/mobile/hrd/cash-advance/'.$first->json('data.id').'/approve')
            ->assertOk();

        $this->actingAs($hr, 'sanctum')
            ->postJson('/api/v1/mobile/hrd/cash-advance/'.$first->json('data.id').'/disburse')
            ->assertOk();

        $this->actingAs($hr, 'sanctum')
            ->postJson('/api/v1/mobile/hrd/cash-advance/'.$first->json('data.id').'/payment', [
                'amount' => 250000,
                'method' => 'manual_cash',
            ])
            ->assertOk();

        $advance = PersonnelCashAdvance::findOrFail($first->json('data.id'));
        $this->assertSame('partially_paid', $advance->status);
        $this->assertSame('250000.00', (string) $advance->remaining_amount);
    }

    public function test_hrd_report_summary_and_recap(): void
    {
        $hr = $this->hrd(['personnel-attendance.report', 'personnel-payroll.report']);
        [$employee, $personnel] = $this->employee('Pegawai Laporan');

        $this->attendance($personnel, '2026-11-01', 'hadir');
        $this->payroll($personnel, $hr);
        $this->leave($personnel, '2026-11-05', '2026-11-06', 'sick');
        PersonnelCashAdvance::create([
            'personnel_id' => $personnel->id,
            'cash_advance_number' => 'KB-TEST-1',
            'request_date' => '2026-11-02',
            'amount' => 100000,
            'remaining_amount' => 100000,
            'installment_amount' => 50000,
            'installment_type' => 'fixed',
            'reason' => 'Kasbon',
            'status' => 'pending',
            'created_by' => $hr->id,
        ]);

        $response = $this->actingAs($hr, 'sanctum')
            ->getJson('/api/v1/mobile/hrd/reports?start_date=2026-11-01&end_date=2026-11-30')
            ->assertOk();
        $response->assertJsonPath('data.summary.attendances.total', 1)
            ->assertJsonPath('data.summary.payroll.net', 5000000)
            ->assertJsonPath('data.summary.leaves.sick', 1)
            ->assertJsonPath('data.attendance_recap.0.full_name', 'Pegawai Laporan');
    }

    public function test_unauthenticated_and_missing_permissions_return_json_errors(): void
    {
        $this->getJson('/api/v1/mobile/hrd/personnel')->assertUnauthorized();

        [$employee] = $this->employee('Pegawai Tanpa Izin');

        $this->actingAs($employee, 'sanctum')
            ->getJson('/api/v1/mobile/hrd/personnel')
            ->assertForbidden();

        $this->actingAs($employee, 'sanctum')
            ->getJson('/api/v1/mobile/hrd/attendance')
            ->assertForbidden();

        $this->actingAs($employee, 'sanctum')
            ->postJson('/api/v1/mobile/hrd/payroll', [
                'personnel_id' => $employee->personnel->id,
                'period_start' => '2026-11-01',
                'period_end' => '2026-11-30',
            ])
            ->assertForbidden();
    }
}
