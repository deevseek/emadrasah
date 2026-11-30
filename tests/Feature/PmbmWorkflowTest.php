<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\PmbmStatus;
use App\Models\AcademicYear;
use App\Models\PmbmApplicant;
use App\Models\PmbmPeriod;
use App\Models\Student;
use App\Models\User;
use App\Services\Pmbm\EnrollmentService;
use App\Services\Pmbm\PaymentService;
use App\Services\Pmbm\ProcessService;
use App\Services\Pmbm\RegistrationService;
use App\Services\Pmbm\WorkflowService;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PmbmWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private PmbmPeriod $period;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);
        $this->admin = User::query()->whereHas('roles', fn ($q) => $q->where('name', 'super-admin'))->firstOrFail();
        $year = AcademicYear::query()->create(['name' => '2026/2027', 'starts_at' => '2026-07-01', 'ends_at' => '2027-06-30', 'is_active' => true]);
        $this->period = PmbmPeriod::query()->create(['academic_year_id' => $year->id, 'number_prefix' => 'PMBM-MIMNU', 'is_open' => true, 'minimum_initial_payment_percent' => 50]);
        $this->period->feeItems()->create(['label' => 'Biaya Pendaftaran', 'amount' => 101000, 'applies_to' => 'all', 'is_active' => true]);
    }

    private function applicant(): PmbmApplicant
    {
        [$applicant] = app(RegistrationService::class)->submit($this->period, [
            'full_name' => 'Ahmad Fauzi', 'nik' => '1234567890123456', 'gender' => 'male', 'birth_date' => '2020-08-15',
            'guardian_name' => 'Siti Aminah', 'guardian_phone' => '081234567890', 'address' => 'Demak',
        ], 'online');
        return $applicant->refresh();
    }

    public function test_initial_payment_is_exactly_half_and_payment_below_threshold_does_not_advance(): void
    {
        $applicant = $this->applicant();
        $this->assertSame(50500, $applicant->initial_payment_amount);
        $payment = app(PaymentService::class)->record($applicant, 50000, 'cash', null, $this->admin);
        app(PaymentService::class)->verify($payment, $this->admin, true, null);
        $this->assertSame(PmbmStatus::WaitingPayment, $applicant->refresh()->status);
        $this->assertSame('partial', $applicant->payment_status);
        $payment = app(PaymentService::class)->record($applicant, 500, 'cash', null, $this->admin);
        app(PaymentService::class)->verify($payment, $this->admin, true, null);
        $this->assertSame(PmbmStatus::PaymentConfirmed, $applicant->refresh()->status);
        $this->assertSame('partial_requirement_met', $applicant->payment_status);
    }

    public function test_invalid_transition_is_rejected(): void
    {
        $applicant = $this->applicant();
        $this->expectException(ValidationException::class);
        app(WorkflowService::class)->transition($applicant, PmbmStatus::Accepted, $this->admin);
    }

    public function test_full_workflow_and_conversion_is_idempotent(): void
    {
        $applicant = $this->applicant();
        $payment = app(PaymentService::class)->record($applicant, 101000, 'cash', null, $this->admin);
        app(PaymentService::class)->verify($payment, $this->admin, true, null);
        $process = app(ProcessService::class);
        $process->scheduleFitting($applicant, ['scheduled_at' => now()->addDay()->toDateTimeString()], $this->admin);
        $process->completeFitting($applicant, ['shirt_size' => 'M', 'bottom_size' => 'M'], $this->admin);
        $this->assertSame(PmbmStatus::WaitingDocumentVerification, $applicant->refresh()->status);
        $this->period->documentRequirements()->create(['code' => 'birth', 'label' => 'Akta', 'is_required' => true, 'is_active' => true]);
        $requirement = $this->period->documentRequirements()->firstOrFail();
        $document = $applicant->documents()->create(['pmbm_document_requirement_id' => $requirement->id, 'path' => 'test.pdf', 'mime_type' => 'application/pdf', 'status' => 'uploaded']);
        $process->verifyDocument($applicant, $document, ['status' => 'valid'], $this->admin);
        $process->scheduleInterview($applicant, ['scheduled_at' => now()->addDay()->toDateTimeString()], $this->admin);
        $process->observe($applicant, ['observed_at' => now()->toDateString(), 'aspects' => ['komunikasi' => 'Baik'], 'recommendation' => 'ready'], $this->admin);
        $process->completeInterview($applicant, ['answers' => [], 'note' => 'Selesai'], $this->admin);
        $process->decide($applicant, ['decision' => 'accepted', 'decision_note' => 'Diterima'], $this->admin);
        $student = app(EnrollmentService::class)->convert($applicant, $this->admin);
        $again = app(EnrollmentService::class)->convert($applicant, $this->admin);
        $this->assertSame($student->id, $again->id);
        $this->assertSame(1, Student::query()->count());
        $this->assertSame(PmbmStatus::Enrolled, $applicant->refresh()->status);
    }

    public function test_rejected_applicant_cannot_download_acceptance_letter(): void
    {
        $applicant = $this->applicant();
        $applicant->update(['status' => PmbmStatus::Rejected]);
        $this->actingAs($this->admin)->get(route('pmbm.admin.acceptance.pdf', $applicant))->assertNotFound();
    }

    public function test_teacher_has_no_pmbm_admin_permission(): void
    {
        $teacher = User::factory()->create();
        $teacher->assignRole('guru');
        $this->actingAs($teacher)->get(route('pmbm.admin.index'))->assertForbidden();
    }

    public function test_offline_registration_requires_permission_and_uses_same_numbering(): void
    {
        $teacher = User::factory()->create();
        $teacher->assignRole('guru');
        $payload = ['full_name' => 'Ahmad Fauzi', 'nik' => '1234567890123456', 'gender' => 'male', 'birth_date' => '2020-08-15', 'guardian_name' => 'Siti Aminah', 'guardian_phone' => '081234567890', 'address' => 'Demak', 'consent' => '1'];
        $this->actingAs($teacher)->post(route('pmbm.admin.store'), $payload)->assertForbidden();
        $this->actingAs($this->admin)->post(route('pmbm.admin.store'), $payload)->assertRedirect();
        $this->assertDatabaseHas('pmbm_applicants', ['registration_source' => 'offline', 'registration_number' => 'PMBM-MIMNU-2026-0001']);
    }

    public function test_unverified_payment_cannot_start_fitting(): void
    {
        $applicant = $this->applicant();
        $this->expectException(ValidationException::class);
        app(ProcessService::class)->scheduleFitting($applicant, ['scheduled_at' => now()->addDay()->toDateTimeString()], $this->admin);
    }

    public function test_rejected_letter_is_not_available_to_public_with_invalid_token(): void
    {
        $applicant = $this->applicant();
        $applicant->update(['status' => PmbmStatus::Rejected]);
        $this->get(route('pmbm.acceptance.pdf', ['applicant' => $applicant, 'token' => str_repeat('x', 48)]))->assertNotFound();
    }

    public function test_role_permissions_follow_pmbm_responsibilities(): void
    {
        $this->assertTrue($this->admin->can('pmbm.enrollment.convert'));
        $this->assertTrue(\App\Models\Role::query()->where('name', 'panitia-pmbm')->firstOrFail()->hasPermissionTo('pmbm.document.verify'));
        $this->assertFalse(\App\Models\Role::query()->where('name', 'panitia-pmbm')->firstOrFail()->hasPermissionTo('pmbm.decision.approve'));
        $this->assertTrue(\App\Models\Role::query()->where('name', 'kepala-madrasah')->firstOrFail()->hasPermissionTo('pmbm.decision.approve'));
        $this->assertFalse(\App\Models\Role::query()->where('name', 'bendahara')->firstOrFail()->hasPermissionTo('pmbm.decision.approve'));
        $this->assertTrue(\App\Models\Role::query()->where('name', 'operator')->firstOrFail()->hasPermissionTo('pmbm.enrollment.convert'));
    }

    public function test_head_can_reject_and_bursar_cannot_decide(): void
    {
        $applicant = $this->applicant();
        $applicant->update(['status' => PmbmStatus::WaitingDecision]);
        $bursar = User::factory()->create();
        $bursar->assignRole('bendahara');
        $payload = ['decision' => 'rejected', 'decision_note' => 'Kuota telah terpenuhi.', 'confirm' => '1'];
        $this->actingAs($bursar)->post(route('pmbm.admin.decision.store', $applicant), $payload)->assertForbidden();
        $head = User::factory()->create();
        $head->assignRole('kepala-madrasah');
        $this->actingAs($head)->post(route('pmbm.admin.decision.store', $applicant), $payload)->assertRedirect();
        $this->assertSame(PmbmStatus::Rejected, $applicant->refresh()->status);
        $this->assertNotNull($applicant->decision_at);
        $this->get(route('pmbm.admin.acceptance.pdf', $applicant))->assertNotFound();
    }
}
