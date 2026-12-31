<?php

declare(strict_types=1);

namespace Tests\Feature\Mobile;

use App\Http\Middleware\VerifyBriSnapBiCallback;
use App\Models\AcademicYear;
use App\Models\Bank\BankTransaction;
use App\Models\Classroom;
use App\Models\ClassroomMembership;
use App\Models\Finance\BriQrisTransaction;
use App\Models\Finance\FeeType;
use App\Models\Finance\StudentInvoice;
use App\Models\Finance\StudentInvoiceItem;
use App\Models\Finance\StudentPayment;
use App\Models\Finance\StudentVirtualAccount;
use App\Models\GradeLevel;
use App\Models\GuardianProfile;
use App\Models\Semester;
use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Illuminate\Support\Str;
use Tests\TestCase;

class FinanceMobileTest extends TestCase
{
    use RefreshDatabase;

    private function userWithPermissions(array $permissions): User
    {
        $user = User::factory()->create([
            'email' => Str::random(20).'@example.test',
            'password' => bcrypt('password123'),
        ]);

        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        $user->givePermissionTo($permissions);

        return $user;
    }

    private function baseContext(): array
    {
        $year = AcademicYear::create([
            'name' => '2026/2027',
            'starts_at' => '2026-07-01',
            'ends_at' => '2027-06-30',
            'is_active' => true,
        ]);
        $grade = GradeLevel::create([
            'number' => 1,
            'name' => 'Kelas Satu',
            'roman_label' => 'I',
            'sort_order' => 1,
        ]);
        $semester = Semester::create([
            'academic_year_id' => $year->id,
            'name' => 'Ganjil',
            'type' => 'ganjil',
            'starts_at' => '2026-07-01',
            'ends_at' => '2026-12-31',
            'is_active' => true,
        ]);
        $classroom = Classroom::create([
            'academic_year_id' => $year->id,
            'grade_level_id' => $grade->id,
            'code' => '1-A',
            'name' => 'A',
            'capacity' => 30,
        ]);

        $students = [];
        foreach (['Siswa Keuangan A', 'Siswa Keuangan B', 'Siswa Keuangan C'] as $index => $name) {
            $students[] = $this->makeStudent($year, $semester, $classroom, $name, '200000000'.($index + 1));
        }

        $staff = $this->userWithPermissions([
            'finance.fee-type.manage',
            'finance.invoice.view',
            'finance.invoice.create',
            'finance.payment.view',
            'finance.payment.create-manual',
            'finance.bri.reconcile',
            'finance.report.view',
        ]);
        $parent = $this->userWithPermissions(['parent.children.view', 'parent.finance.view']);
        $guardian = GuardianProfile::create([
            'user_id' => $parent->id,
            'name' => 'Ortu Keuangan',
            'is_active' => true,
        ]);
        StudentGuardian::create([
            'guardian_id' => $guardian->id,
            'student_id' => $students[0]->id,
            'relationship' => 'ayah',
            'is_primary' => true,
            'can_view_academic' => true,
            'can_view_finance' => true,
            'can_request_leave' => true,
        ]);

        $otherParent = $this->userWithPermissions(['parent.children.view', 'parent.finance.view']);
        $otherGuardian = GuardianProfile::create([
            'user_id' => $otherParent->id,
            'name' => 'Ortu Lain',
            'is_active' => true,
        ]);
        StudentGuardian::create([
            'guardian_id' => $otherGuardian->id,
            'student_id' => $students[1]->id,
            'relationship' => 'ibu',
            'is_primary' => true,
            'can_view_academic' => true,
            'can_view_finance' => true,
            'can_request_leave' => true,
        ]);

        return [
            'year' => $year,
            'semester' => $semester,
            'classroom' => $classroom,
            'students' => $students,
            'staff' => $staff,
            'parent' => $parent,
            'otherParent' => $otherParent,
            'otherStudent' => $students[1],
        ];
    }

    private function makeStudent(AcademicYear $year, Semester $semester, Classroom $classroom, string $name, string $nisn): Student
    {
        $student = Student::create([
            'full_name' => $name,
            'nisn' => $nisn,
            'gender' => 'male',
            'birth_date' => '2015-01-01',
            'status' => 'active',
        ]);

        ClassroomMembership::create([
            'student_id' => $student->id,
            'classroom_id' => $classroom->id,
            'academic_year_id' => $year->id,
            'status' => 'active',
            'joined_at' => '2026-07-01',
        ]);

        return $student;
    }

    private function feeType(): FeeType
    {
        return FeeType::firstOrCreate(['code' => 'SPP'], ['name' => 'SPP']);
    }

    private function invoice(
        Student $student,
        AcademicYear $year,
        Semester $semester,
        string $month = '2026-11-01',
        string $status = 'open',
        float $total = 300000,
        float $paid = 0,
        ?string $number = null,
    ): StudentInvoice {
        $invoice = StudentInvoice::create([
            'student_id' => $student->id,
            'academic_year_id' => $year->id,
            'semester_id' => $semester->id,
            'invoice_number' => $number ?? 'INV-'.$student->id.'-'.str_replace('-', '', $month),
            'billing_month' => $month,
            'issue_date' => '2026-11-01',
            'due_date' => '2026-11-10',
            'subtotal' => $total,
            'discount' => 0,
            'penalty' => 0,
            'total' => $total,
            'paid_amount' => $paid,
            'outstanding_amount' => max(0, $total - $paid),
            'status' => $status,
        ]);

        StudentInvoiceItem::create([
            'invoice_id' => $invoice->id,
            'fee_type_id' => $this->feeType()->id,
            'description' => 'SPP '.substr($month, 0, 7),
            'qty' => 1,
            'unit_amount' => $total,
            'amount' => $total,
        ]);

        return $invoice;
    }

    private function payment(
        Student $student,
        StudentInvoice $invoice,
        float $amount,
        string $method = 'cash',
        ?string $reference = null,
        string $status = 'succeeded',
        string $source = 'manual',
        ?string $paidAt = null,
    ): StudentPayment {
        $payment = StudentPayment::create([
            'student_id' => $student->id,
            'invoice_id' => $invoice->id,
            'payment_number' => 'PAY-'.Str::upper(Str::random(10)),
            'payment_method' => $method,
            'bank_provider' => $method === 'bri_briva' || $method === 'bri_qris' ? 'BRI' : null,
            'bank_reference' => $reference,
            'amount' => $amount,
            'paid_at' => $paidAt ?? now(),
            'status' => $status,
            'source' => $source,
        ]);

        $paidTotal = (float) $invoice->paid_amount + ($status === 'succeeded' ? $amount : 0);
        $outstanding = max(0, (float) $invoice->total - $paidTotal);
        $invoice->update([
            'paid_amount' => $paidTotal,
            'outstanding_amount' => $outstanding,
            'status' => $status === 'succeeded'
                ? ($outstanding === 0 ? 'paid' : 'partial')
                : $invoice->status,
        ]);

        return $payment;
    }

    public function test_unauthenticated_and_forbidden_access(): void
    {
        $ctx = $this->baseContext();
        $this->getJson('/api/v1/mobile/finance/invoices')->assertUnauthorized();
        $this->getJson('/api/v1/mobile/finance/payments')->assertUnauthorized();

        $this->actingAs($ctx['parent'], 'sanctum')
            ->getJson('/api/v1/mobile/finance/invoices')
            ->assertForbidden();
        $this->actingAs($ctx['parent'], 'sanctum')
            ->postJson('/api/v1/mobile/finance/payments', [
                'invoice_id' => 1,
                'amount' => 1000,
                'payment_method' => 'cash',
                'paid_at' => now()->toDateString(),
            ])
            ->assertForbidden();

        $viewer = $this->userWithPermissions(['finance.payment.view', 'finance.invoice.view']);
        $invoice = $this->invoice($ctx['students'][2], $ctx['year'], $ctx['semester']);
        $this->actingAs($viewer, 'sanctum')
            ->postJson('/api/v1/mobile/finance/payments', [
                'invoice_id' => $invoice->id,
                'amount' => 1000,
                'payment_method' => 'cash',
                'paid_at' => now()->toDateString(),
            ])
            ->assertForbidden();
    }

    public function test_invoice_list_filter_search_pagination_and_detail_masking(): void
    {
        $ctx = $this->baseContext();
        foreach ($ctx['students'] as $student) {
            $this->invoice($student, $ctx['year'], $ctx['semester'], '2026-11-01', 'open', 300000, 0);
        }
        $this->invoice($ctx['students'][0], $ctx['year'], $ctx['semester'], '2026-10-01', 'partial', 300000, 100000, 'INV-OLD');

        $this->actingAs($ctx['staff'], 'sanctum')
            ->getJson('/api/v1/mobile/finance/invoices?status=open&per_page=2&sort=invoice_number')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 3)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.student.full_name', 'Siswa Keuangan A');

        $this->actingAs($ctx['staff'], 'sanctum')
            ->getJson('/api/v1/mobile/finance/invoices?search=Siswa Keuangan B&per_page=10')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 1)
            ->assertJsonPath('data.0.student.full_name', 'Siswa Keuangan B');

        $invoice = StudentInvoice::where('invoice_number', 'INV-OLD')->firstOrFail();
        $this->actingAs($ctx['staff'], 'sanctum')
            ->getJson('/api/v1/mobile/finance/invoices/'.$invoice->id)
            ->assertOk()
            ->assertJsonPath('data.invoice_number', 'INV-OLD')
            ->assertJsonPath('data.student.full_name', 'Siswa Keuangan A')
            ->assertJsonPath('data.outstanding_amount', 200000)
            ->assertJsonCount(1, 'data.items')
            ->assertJsonMissingPath('data.student.nis')
            ->assertJsonMissingPath('data.student.nisn')
            ->assertJsonMissingPath('data.student.address')
            ->assertJsonMissingPath('data.student.phone');
    }

    public function test_spp_preview_and_generate_are_idempotent(): void
    {
        $ctx = $this->baseContext();
        $student = $ctx['students'][0];
        $payload = [
            'academic_year_id' => $ctx['year']->id,
            'semester_id' => $ctx['semester']->id,
            'billing_month' => now()->format('Y-m'),
            'classroom_id' => $ctx['classroom']->id,
            'fee_type_id' => $this->feeType()->id,
            'amount' => 250000,
            'due_date' => now()->addDays(10)->toDateString(),
        ];

        $this->actingAs($ctx['staff'], 'sanctum')
            ->postJson('/api/v1/mobile/finance/spp/preview', $payload)
            ->assertOk()
            ->assertJsonPath('data.summary.students', 3)
            ->assertJsonPath('data.summary.to_create', 3)
            ->assertJsonPath('data.summary.to_skip', 0)
            ->assertJsonPath('data.summary.amount', 750000);

        $this->actingAs($ctx['staff'], 'sanctum')
            ->postJson('/api/v1/mobile/finance/spp/generate', $payload, ['Idempotency-Key' => 'spp-'.Str::random(10)])
            ->assertOk()
            ->assertJsonPath('data.created', 3)
            ->assertJsonPath('data.skipped', 0);

        $this->assertDatabaseCount('student_invoices', 3);

        $this->actingAs($ctx['staff'], 'sanctum')
            ->postJson('/api/v1/mobile/finance/spp/generate', $payload, ['Idempotency-Key' => 'spp-'.Str::random(10)])
            ->assertOk()
            ->assertJsonPath('data.created', 0)
            ->assertJsonPath('data.skipped', 3);

        $this->assertDatabaseCount('student_invoices', 3);

        $this->actingAs($ctx['staff'], 'sanctum')
            ->postJson('/api/v1/mobile/finance/spp/preview', $payload)
            ->assertOk()
            ->assertJsonPath('data.summary.to_create', 0)
            ->assertJsonPath('data.summary.to_skip', 3);
    }

    public function test_manual_payment_validation_idempotency_and_invoice_consistency(): void
    {
        $ctx = $this->baseContext();
        $invoice = $this->invoice($ctx['students'][2], $ctx['year'], $ctx['semester'], '2026-11-01', 'open', 300000, 0);

        $payload = [
            'invoice_id' => $invoice->id,
            'amount' => 100000,
            'payment_method' => 'cash',
            'paid_at' => now()->toDateString(),
            'note' => 'Bayar sebagian',
        ];
        $key = 'pay-'.Str::random(10);

        $this->actingAs($ctx['staff'], 'sanctum')
            ->postJson('/api/v1/mobile/finance/payments', $payload, ['Idempotency-Key' => $key])
            ->assertOk()
            ->assertJsonPath('data.amount', 100000)
            ->assertJsonPath('data.status', 'succeeded');

        $this->assertDatabaseCount('student_payments', 1);
        $this->assertDatabaseHas('student_invoices', [
            'id' => $invoice->id,
            'paid_amount' => 100000,
            'outstanding_amount' => 200000,
            'status' => 'partial',
        ]);

        $this->actingAs($ctx['staff'], 'sanctum')
            ->postJson('/api/v1/mobile/finance/payments', $payload, ['Idempotency-Key' => $key])
            ->assertOk()
            ->assertJsonPath('idempotent', true);

        $this->assertDatabaseCount('student_payments', 1);

        $this->actingAs($ctx['staff'], 'sanctum')
            ->postJson('/api/v1/mobile/finance/payments', array_merge($payload, ['amount' => 400000]), ['Idempotency-Key' => 'pay-over-'.Str::random(10)])
            ->assertStatus(422);

        $this->actingAs($ctx['staff'], 'sanctum')
            ->postJson('/api/v1/mobile/finance/payments', array_merge($payload, ['amount' => 0]), ['Idempotency-Key' => 'pay-zero-'.Str::random(10)])
            ->assertStatus(422);

        $this->actingAs($ctx['staff'], 'sanctum')
            ->postJson('/api/v1/mobile/finance/payments', array_merge($payload, ['payment_method' => 'bri_briva', 'bank_reference' => null]), ['Idempotency-Key' => 'pay-ref-'.Str::random(10)])
            ->assertStatus(422);

        $this->assertDatabaseCount('student_payments', 1);
        $this->assertDatabaseHas('student_invoices', [
            'id' => $invoice->id,
            'paid_amount' => 100000,
            'outstanding_amount' => 200000,
        ]);

        $this->actingAs($ctx['staff'], 'sanctum')
            ->getJson('/api/v1/mobile/finance/payments?payment_method=cash&per_page=10')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 1)
            ->assertJsonPath('data.0.amount', 100000)
            ->assertJsonPath('data.0.invoice.invoice_number', $invoice->invoice_number);
    }

    public function test_bri_briva_and_qris_callbacks_are_idempotent(): void
    {
        $ctx = $this->baseContext();
        $this->withoutMiddleware(VerifyBriSnapBiCallback::class);

        $invoiceA = $this->invoice($ctx['students'][0], $ctx['year'], $ctx['semester'], '2026-11-01', 'open', 300000, 0);
        $vaA = StudentVirtualAccount::create([
            'student_id' => $ctx['students'][0]->id,
            'invoice_id' => $invoiceA->id,
            'provider' => 'BRI',
            'mode' => 'briva',
            'virtual_account_number' => '123456789012345',
            'customer_number' => '123456789012',
            'external_id' => 'EXT-VA-A',
            'status' => 'active',
            'expires_at' => now()->addDays(30),
        ]);

        $payloadA = [
            'virtualAccountData' => [
                'virtualAccountNo' => $vaA->virtual_account_number,
                'referenceNo' => 'REF-BRIVA-1',
                'partnerReferenceNo' => 'PARTNER-BRIVA-1',
                'paidAmount' => ['value' => '300000.00', 'currency' => 'IDR'],
                'trxDateTime' => now()->toIso8601String(),
            ],
        ];

        $this->postJson('/api/bri/snap-bi/briva/payment', $payloadA)
            ->assertOk();
        $this->assertDatabaseHas('student_payments', [
            'invoice_id' => $invoiceA->id,
            'payment_method' => 'bri_briva',
            'bank_reference' => 'REF-BRIVA-1',
        ]);
        $this->assertDatabaseHas('student_invoices', [
            'id' => $invoiceA->id,
            'status' => 'paid',
            'outstanding_amount' => 0,
        ]);

        $this->postJson('/api/bri/snap-bi/briva/payment', $payloadA)
            ->assertOk();
        $this->assertDatabaseCount('student_payments', 1);
        $this->assertDatabaseCount('bank_transactions', 1);

        $invoiceB = $this->invoice($ctx['students'][1], $ctx['year'], $ctx['semester'], '2026-11-01', 'open', 300000, 0);
        $qris = BriQrisTransaction::create([
            'invoice_id' => $invoiceB->id,
            'partner_reference' => 'QRIS-PARTNER-1',
            'provider_reference' => 'REF-QRIS-1',
            'qr_content' => 'QRIS-TEST',
            'amount' => 300000,
            'status' => 'pending',
            'expires_at' => now()->addMinutes(30),
        ]);

        $payloadB = [
            'originalPartnerReferenceNo' => 'QRIS-PARTNER-1',
            'originalReferenceNo' => 'REF-QRIS-1',
            'amount' => ['value' => '300000.00', 'currency' => 'IDR'],
            'latestTransactionStatus' => '00',
            'paidTime' => now()->toIso8601String(),
        ];

        $this->postJson('/api/bri/snap-bi/qris/payment', $payloadB)
            ->assertOk();
        $this->assertDatabaseHas('student_payments', [
            'invoice_id' => $invoiceB->id,
            'payment_method' => 'bri_qris',
            'bank_reference' => 'REF-QRIS-1',
        ]);
        $this->assertDatabaseHas('student_invoices', [
            'id' => $invoiceB->id,
            'status' => 'paid',
        ]);

        $this->postJson('/api/bri/snap-bi/qris/payment', $payloadB)
            ->assertOk();
        $this->assertDatabaseCount('student_payments', 2);
        $this->assertDatabaseCount('bank_transactions', 2);
    }

    public function test_reconciliation_endpoint_is_idempotent_and_validates_amount(): void
    {
        $ctx = $this->baseContext();
        $invoice = $this->invoice($ctx['students'][0], $ctx['year'], $ctx['semester'], '2026-11-01', 'open', 300000, 0);
        $va = StudentVirtualAccount::create([
            'student_id' => $ctx['students'][0]->id,
            'invoice_id' => $invoice->id,
            'provider' => 'BRI',
            'mode' => 'briva',
            'virtual_account_number' => '987654321098765',
            'customer_number' => '987654321098',
            'external_id' => 'EXT-VA-RECON',
            'status' => 'active',
            'expires_at' => now()->addDays(30),
        ]);
        $transaction = BankTransaction::create([
            'provider' => 'BRI',
            'external_id' => 'EXT-TXN-RECON',
            'provider_reference' => 'REF-RECON-1',
            'partner_reference' => 'PARTNER-RECON-1',
            'virtual_account_number' => $va->virtual_account_number,
            'transaction_type' => 'briva_payment',
            'amount' => 300000,
            'status' => 'unmatched',
            'occurred_at' => now(),
        ]);

        $this->actingAs($ctx['staff'], 'sanctum')
            ->postJson('/api/v1/mobile/finance/bri/reconciliation/'.$transaction->id)
            ->assertOk()
            ->assertJsonPath('data.status', 'matched')
            ->assertJsonPath('data.payment_number', fn ($value) => is_string($value) && str_starts_with($value, 'PAY-'));

        $this->actingAs($ctx['staff'], 'sanctum')
            ->postJson('/api/v1/mobile/finance/bri/reconciliation/'.$transaction->id)
            ->assertOk()
            ->assertJsonPath('data.status', 'matched');

        $this->assertDatabaseCount('student_payments', 1);
        $this->assertDatabaseHas('bank_transactions', [
            'id' => $transaction->id,
            'status' => 'matched',
        ]);

        $this->actingAs($ctx['staff'], 'sanctum')
            ->postJson('/api/v1/mobile/finance/bri/reconciliation', ['transaction_id' => $transaction->id])
            ->assertOk()
            ->assertJsonPath('data.status', 'matched');

        $invoice2 = $this->invoice($ctx['students'][1], $ctx['year'], $ctx['semester'], '2026-12-01', 'open', 300000, 0);
        $va2 = StudentVirtualAccount::create([
            'student_id' => $ctx['students'][1]->id,
            'invoice_id' => $invoice2->id,
            'provider' => 'BRI',
            'mode' => 'briva',
            'virtual_account_number' => '555555555555555',
            'customer_number' => '555555555555',
            'external_id' => 'EXT-VA-RECON2',
            'status' => 'active',
            'expires_at' => now()->addDays(30),
        ]);
        $transaction2 = BankTransaction::create([
            'provider' => 'BRI',
            'external_id' => 'EXT-TXN-RECON2',
            'provider_reference' => 'REF-RECON-2',
            'partner_reference' => 'PARTNER-RECON-2',
            'virtual_account_number' => $va2->virtual_account_number,
            'transaction_type' => 'briva_payment',
            'amount' => 400000,
            'status' => 'unmatched',
            'occurred_at' => now(),
        ]);

        $this->actingAs($ctx['staff'], 'sanctum')
            ->postJson('/api/v1/mobile/finance/bri/reconciliation/'.$transaction2->id)
            ->assertStatus(422);
    }

    public function test_finance_report_summary_and_export_do_not_leak_secrets(): void
    {
        $ctx = $this->baseContext();
        $invoice = $this->invoice($ctx['students'][0], $ctx['year'], $ctx['semester'], '2026-11-01', 'partial', 300000, 100000);
        $this->payment($ctx['students'][0], $invoice, 100000, 'cash', 'PAY-SECRET-TEST', 'succeeded', 'manual', '2026-11-05 10:00:00');

        $this->actingAs($ctx['staff'], 'sanctum')
            ->getJson('/api/v1/mobile/finance/reports?month=2026-11')
            ->assertOk()
            ->assertJsonPath('data.payments.count', 1)
            ->assertJsonPath('data.payments.total', 100000)
            ->assertJsonPath('data.invoices.count', 1)
            ->assertJsonPath('data.invoices.total', 300000);

        $response = $this->actingAs($ctx['staff'], 'sanctum')
            ->getJson('/api/v1/mobile/finance/reports/export?month=2026-11')
            ->assertOk();
        $response->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $body = $response->getContent();
        $this->assertStringContainsString('Siswa Keuangan A', $body);
        $this->assertStringNotContainsString('raw_payload', $body);
        $this->assertStringNotContainsString('provider_secret', $body);
        $this->assertStringNotContainsString('receipt_verification_token', $body);
        $this->assertStringNotContainsString('bank_account', $body);
    }

    public function test_parent_read_only_filters_search_and_isolation(): void
    {
        $ctx = $this->baseContext();
        $student = $ctx['students'][0];
        $other = $ctx['otherStudent'];
        $invoice1 = $this->invoice($student, $ctx['year'], $ctx['semester'], '2026-11-01', 'open', 300000, 0);
        $invoice2 = $this->invoice($student, $ctx['year'], $ctx['semester'], '2026-12-01', 'partial', 300000, 100000, 'INV-PARENT-2');
        $this->payment($student, $invoice1, 100000, 'cash', 'PARENT-PAY-1');
        $parentPayment = $this->payment($student, $invoice2, 100000, 'bri_briva', 'PARENT-PAY-2');

        $this->actingAs($ctx['parent'], 'sanctum')
            ->getJson('/api/v1/mobile/parent/children/'.$student->id.'/invoices?per_page=1')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 2)
            ->assertJsonCount(1, 'data.invoices');

        $this->actingAs($ctx['parent'], 'sanctum')
            ->getJson('/api/v1/mobile/parent/children/'.$student->id.'/invoices?search=INV-PARENT-2')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 1)
            ->assertJsonPath('data.invoices.0.invoice_number', 'INV-PARENT-2');

        $this->actingAs($ctx['parent'], 'sanctum')
            ->getJson('/api/v1/mobile/parent/children/'.$student->id.'/payments?payment_method=bri_briva')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 1)
            ->assertJsonPath('data.payments.0.payment_number', $parentPayment->payment_number);

        $this->actingAs($ctx['parent'], 'sanctum')
            ->getJson('/api/v1/mobile/parent/children/'.$other->id.'/invoices')
            ->assertForbidden();
        $this->actingAs($ctx['parent'], 'sanctum')
            ->getJson('/api/v1/mobile/parent/children/'.$other->id.'/payments')
            ->assertForbidden();

        $this->actingAs($ctx['parent'], 'sanctum')
            ->postJson('/api/v1/mobile/finance/payments', [
                'invoice_id' => $invoice1->id,
                'amount' => 1000,
                'payment_method' => 'cash',
                'paid_at' => now()->toDateString(),
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('student_payments', 2);
    }

    public function test_fee_type_list_create_update_and_toggle(): void
    {
        $ctx = $this->baseContext();
        $this->feeType();

        $this->actingAs($ctx['staff'], 'sanctum')
            ->getJson('/api/v1/mobile/finance/fee-types?search=SPP')
            ->assertOk()
            ->assertJsonPath('data.0.code', 'SPP');

        $this->actingAs($ctx['staff'], 'sanctum')
            ->postJson('/api/v1/mobile/finance/fee-types', [
                'code' => 'LOMBOK',
                'name' => 'Lomba',
                'active' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.code', 'LOMBOK');

        $this->actingAs($ctx['staff'], 'sanctum')
            ->postJson('/api/v1/mobile/finance/fee-types', [
                'code' => 'LOMBOK',
                'name' => 'Lomba',
            ])
            ->assertStatus(422);

        $feeType = FeeType::where('code', 'LOMBOK')->firstOrFail();
        $this->actingAs($ctx['staff'], 'sanctum')
            ->putJson('/api/v1/mobile/finance/fee-types/'.$feeType->id, [
                'code' => 'LOMBOK2',
                'name' => 'Lomba Baru',
            ])
            ->assertOk()
            ->assertJsonPath('data.code', 'LOMBOK2');

        $this->actingAs($ctx['staff'], 'sanctum')
            ->patchJson('/api/v1/mobile/finance/fee-types/'.$feeType->id.'/toggle')
            ->assertOk()
            ->assertJsonPath('data.active', false);
    }
}