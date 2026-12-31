<?php

declare(strict_types=1);

namespace Tests\Feature\Mobile;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\ClassroomMembership;
use App\Models\Finance\FeeType;
use App\Models\Finance\StudentInvoice;
use App\Models\Finance\StudentInvoiceItem;
use App\Models\Finance\StudentPayment;
use App\Models\GradeLevel;
use App\Models\GuardianProfile;
use App\Models\LessonSchedule;
use App\Models\Personnel;
use App\Models\Semester;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\StudentGuardian;
use App\Models\StudentLeaveRequest;
use App\Models\TeacherConsultation;
use App\Models\TeacherConsultationMessage;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class ParentPortalTest extends TestCase
{
    use RefreshDatabase;

    private function parentPermissions(): array
    {
        return [
            'parent.children.view',
            'parent.schedule.view',
            'parent.attendance.view',
            'parent.leave.create',
            'parent.leave.view',
            'parent.finance.view',
            'parent.consultation.use',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function context(): array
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
        $subject = \App\Models\AcademicSubject::create(['code' => 'PAT', 'name' => 'Pendidikan Agama']);

        $teacher = User::factory()->create([
            'email' => 'guru-wali.example.test',
            'password' => bcrypt('password123'),
        ]);
        $personnel = Personnel::create([
            'full_name' => 'Guru Wali',
            'gender' => 'male',
            'employment_status' => 'pegawai',
            'position' => 'Guru',
            'user_id' => $teacher->id,
            'is_active' => true,
        ]);
        $classroom->update(['homeroom_personnel_id' => $personnel->id]);

        $student = $this->makeStudent($year, $semester, $classroom, 'Siswa A', '0000000000001');
        $sisaB = $this->makeStudent($year, $semester, $classroom, 'Siswa B', '0000000000002');
        $other = $this->makeStudent($year, $semester, $classroom, 'Siswa Lain', '0000000000003');

        $parent = User::factory()->create([
            'email' => 'ortu.example.test',
            'password' => bcrypt('password123'),
        ]);
        $guardian = GuardianProfile::create([
            'user_id' => $parent->id,
            'name' => 'Ortu A',
            'phone_number' => '081200000001',
            'relationship' => 'ayah',
            'is_active' => true,
        ]);

        foreach ([$student->id, $sisaB->id] as $studentId) {
            StudentGuardian::create([
                'guardian_id' => $guardian->id,
                'student_id' => $studentId,
                'relationship' => 'ayah',
                'is_primary' => $studentId === $student->id,
                'can_view_academic' => true,
                'can_view_finance' => true,
                'can_request_leave' => true,
            ]);
        }

        $permissions = $this->parentPermissions();
        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        $parent->givePermissionTo($permissions);

        return [
            'year' => $year,
            'grade' => $grade,
            'semester' => $semester,
            'classroom' => $classroom,
            'subject' => $subject,
            'teacher' => $teacher,
            'personnel' => $personnel,
            'student' => $student,
            'sisaB' => $sisaB,
            'other' => $other,
            'parent' => $parent,
            'guardian' => $guardian,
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

    private function invoiceFor(Student $student, AcademicYear $year, Semester $semester, string $number = 'INV-001'): StudentInvoice
    {
        $fee = FeeType::create(['code' => 'SPP', 'name' => 'SPP']);
        $invoice = StudentInvoice::create([
            'student_id' => $student->id,
            'academic_year_id' => $year->id,
            'semester_id' => $semester->id,
            'invoice_number' => $number,
            'billing_month' => '2026-11-01',
            'issue_date' => '2026-11-01',
            'due_date' => '2026-11-10',
            'subtotal' => '300000',
            'discount' => 0,
            'penalty' => 0,
            'total' => '300000',
            'paid_amount' => '100000',
            'outstanding_amount' => '200000',
            'status' => 'partial',
        ]);

        StudentInvoiceItem::create([
            'invoice_id' => $invoice->id,
            'fee_type_id' => $fee->id,
            'description' => 'SPP November',
            'qty' => 1,
            'unit_amount' => '300000',
            'amount' => '300000',
        ]);

        return $invoice;
    }

    private function paymentFor(Student $student, StudentInvoice $invoice): StudentPayment
    {
        return StudentPayment::create([
            'student_id' => $student->id,
            'invoice_id' => $invoice->id,
            'payment_number' => 'PAY-001',
            'payment_method' => 'transfer',
            'amount' => '100000',
            'paid_at' => '2026-11-05 10:00:00',
            'status' => 'succeeded',
            'source' => 'manual',
            'bank_reference' => 'SECRET-BANK-REF',
        ]);
    }

    public function test_children_list_only_linked_child_and_paginates(): void
    {
        $ctx = $this->context();
        $parent = $ctx['parent'];

        $this->actingAs($parent, 'sanctum')
            ->getJson('/api/v1/mobile/parent/children?per_page=1')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 2)
            ->assertJsonPath('meta.pagination.per_page', 1)
            ->assertJsonCount(1, 'data.children');

        $names = collect($this->actingAs($parent, 'sanctum')
            ->getJson('/api/v1/mobile/parent/children')
            ->assertOk()
            ->json('data.children'))
            ->pluck('full_name')
            ->all();

        $this->assertContains('Siswa A', $names);
        $this->assertContains('Siswa B', $names);
        $this->assertNotContains('Siswa Lain', $names);

        $this->actingAs($parent, 'sanctum')
            ->getJson('/api/v1/mobile/parent/children?q=Siswa B')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 1)
            ->assertJsonPath('data.children.0.full_name', 'Siswa B');
    }

    public function test_child_detail_masks_sensitive_fields_and_shows_finance_summary(): void
    {
        $ctx = $this->context();
        $invoice = $this->invoiceFor($ctx['student'], $ctx['year'], $ctx['semester']);
        $this->paymentFor($ctx['student'], $invoice);

        $this->actingAs($ctx['parent'], 'sanctum')
            ->getJson('/api/v1/mobile/parent/children/'.$ctx['student']->id)
            ->assertOk()
            ->assertJsonPath('data.child.full_name', 'Siswa A')
            ->assertJsonPath('data.child.capabilities.can_view_finance', true)
            ->assertJsonPath('data.child.capabilities.can_request_leave', true)
            ->assertJsonPath('data.finance_summary.unpaid_count', 1)
            ->assertJsonPath('data.finance_summary.total_outstanding', 200000)
            ->assertJsonMissingPath('data.child.nis')
            ->assertJsonMissingPath('data.child.address')
            ->assertJsonMissingPath('data.child.phone');
    }

    public function test_parent_cannot_access_another_child(): void
    {
        $ctx = $this->context();
        $other = $ctx['other'];
        $parent = $ctx['parent'];

        $this->actingAs($parent, 'sanctum')
            ->getJson('/api/v1/mobile/parent/children/'.$other->id)
            ->assertForbidden();

        $this->actingAs($parent, 'sanctum')
            ->getJson('/api/v1/mobile/parent/children/'.$other->id.'/invoices')
            ->assertForbidden();

        $this->actingAs($parent, 'sanctum')
            ->getJson('/api/v1/mobile/parent/children/'.$other->id.'/payments')
            ->assertForbidden();

        $this->actingAs($parent, 'sanctum')
            ->getJson('/api/v1/mobile/parent/children/'.$other->id.'/consultation')
            ->assertForbidden();
    }

    public function test_schedule_returns_current_next_and_filters_by_day(): void
    {
        $ctx = $this->context();
        $now = now('Asia/Jakarta');
        $day = $now->dayOfWeekIso;
        $currentStart = $now->copy()->subHours(2)->format('H:i:s');
        $currentEnd = $now->copy()->addMinutes(30)->format('H:i:s');
        $nextStart = $now->copy()->addHours(2)->format('H:i:s');
        $nextEnd = $now->copy()->addHours(3)->format('H:i:s');

        foreach ([[$currentStart, $currentEnd], [$nextStart, $nextEnd]] as [$start, $end]) {
            LessonSchedule::create([
                'academic_year_id' => $ctx['year']->id,
                'semester_id' => $ctx['semester']->id,
                'classroom_id' => $ctx['classroom']->id,
                'academic_subject_id' => $ctx['subject']->id,
                'personnel_id' => $ctx['personnel']->id,
                'day_of_week' => $day,
                'start_time' => $start,
                'end_time' => $end,
                'room' => 'Ruang 1',
                'active' => true,
            ]);
        }

        $this->actingAs($ctx['parent'], 'sanctum')
            ->getJson('/api/v1/mobile/parent/children/'.$ctx['student']->id.'/schedule')
            ->assertOk()
            ->assertJsonPath('data.current.start_time', substr($currentStart, 0, 5))
            ->assertJsonPath('data.next.start_time', substr($nextStart, 0, 5))
            ->assertJsonCount(2, 'data.today')
            ->assertJsonPath('data.schedules.0.subject.name', 'Pendidikan Agama');

        $this->actingAs($ctx['parent'], 'sanctum')
            ->getJson('/api/v1/mobile/parent/children/'.$ctx['student']->id.'/schedule?day='.($day % 7 + 1))
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 0);
    }

    public function test_attendance_list_filter_summary_and_pagination(): void
    {
        $ctx = $this->context();
        $student = $ctx['student'];
        $rows = [
            ['2026-11-02', 'present'],
            ['2026-11-03', 'sick'],
            ['2026-11-04', 'permitted'],
            ['2026-11-05', 'absent'],
        ];

        foreach ($rows as [$date, $status]) {
            StudentAttendance::create([
                'academic_year_id' => $ctx['year']->id,
                'semester_id' => $ctx['semester']->id,
                'classroom_id' => $ctx['classroom']->id,
                'student_id' => $student->id,
                'attendance_date' => $date,
                'status' => $status,
                'source' => 'manual',
                'recorded_by' => $ctx['teacher']->id,
            ]);
        }

        $this->actingAs($ctx['parent'], 'sanctum')
            ->getJson('/api/v1/mobile/parent/children/'.$student->id.'/attendances?per_page=2')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 4)
            ->assertJsonCount(2, 'data.attendances')
            ->assertJsonPath('data.summary.total', 4)
            ->assertJsonPath('data.summary.counts.present', 1)
            ->assertJsonPath('data.summary.counts.sick', 1);

        $this->actingAs($ctx['parent'], 'sanctum')
            ->getJson('/api/v1/mobile/parent/children/'.$student->id.'/attendances?status=sick')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 1)
            ->assertJsonPath('data.attendances.0.status', 'sick');
    }

    public function test_leave_store_validates_and_prevents_overlap(): void
    {
        $ctx = $this->context();
        $student = $ctx['student'];
        $payload = [
            'start_date' => '2026-11-10',
            'end_date' => '2026-11-12',
            'leave_type' => 'sick',
            'reason' => 'Anda demam',
        ];

        $this->actingAs($ctx['parent'], 'sanctum')
            ->postJson('/api/v1/mobile/parent/children/'.$student->id.'/leave-requests', $payload)
            ->assertCreated()
            ->assertJsonPath('data.leave_type', 'sick')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.status_label', 'Menunggu persetujuan');

        $this->actingAs($ctx['parent'], 'sanctum')
            ->postJson('/api/v1/mobile/parent/children/'.$student->id.'/leave-requests', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('start_date');

        $this->actingAs($ctx['parent'], 'sanctum')
            ->postJson('/api/v1/mobile/parent/children/'.$student->id.'/leave-requests', [
                'start_date' => '2026-11-20',
                'end_date' => '2026-11-21',
                'leave_type' => 'permission',
                'reason' => 'Keperluan keluarga',
            ])
            ->assertCreated();

        $this->actingAs($ctx['parent'], 'sanctum')
            ->getJson('/api/v1/mobile/parent/children/'.$student->id.'/leave-requests')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 2);

        $this->actingAs($ctx['parent'], 'sanctum')
            ->postJson('/api/v1/mobile/parent/children/'.$student->id.'/leave-requests', [
                'start_date' => '2026-11-25',
                'end_date' => '2026-11-24',
                'leave_type' => 'sick',
                'reason' => 'Rentang tidak valid',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('end_date');

        $this->assertSame(2, StudentLeaveRequest::where('student_id', $student->id)->count());
    }

    public function test_invoices_and_payments_hide_bank_data_and_receipt_is_private(): void
    {
        $ctx = $this->context();
        $student = $ctx['student'];
        $invoice = $this->invoiceFor($student, $ctx['year'], $ctx['semester']);
        $payment = $this->paymentFor($student, $invoice);

        $this->actingAs($ctx['parent'], 'sanctum')
            ->getJson('/api/v1/mobile/parent/children/'.$student->id.'/invoices?status=partial')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 1)
            ->assertJsonPath('data.invoices.0.status_label', 'Belum lunas (sebagian)')
            ->assertJsonPath('data.invoices.0.outstanding_amount', 200000);

        $this->actingAs($ctx['parent'], 'sanctum')
            ->getJson('/api/v1/mobile/parent/children/'.$student->id.'/invoices/'.$invoice->id)
            ->assertOk()
            ->assertJsonPath('data.items.0.description', 'SPP November');

        $this->actingAs($ctx['parent'], 'sanctum')
            ->getJson('/api/v1/mobile/parent/children/'.$student->id.'/payments')
            ->assertOk()
            ->assertJsonPath('data.payments.0.payment_number', 'PAY-001')
            ->assertJsonPath('data.payments.0.status_label', 'Sukses')
            ->assertJsonMissingPath('data.payments.0.receipt_verification_token')
            ->assertJsonMissingPath('data.payments.0.metadata');

        $this->assertStringNotContainsString('SECRET-BANK-REF', $this->actingAs($ctx['parent'], 'sanctum')
            ->getJson('/api/v1/mobile/parent/children/'.$student->id.'/payments')
            ->assertOk()
            ->getContent());

        $this->actingAs($ctx['parent'], 'sanctum')
            ->getJson('/api/v1/mobile/parent/children/'.$student->id.'/payments/'.$payment->id.'/receipt')
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->actingAs($ctx['parent'], 'sanctum')
            ->getJson('/api/v1/mobile/parent/children/'.$student->id.'/invoices/999999')
            ->assertNotFound();
    }

    public function test_consultation_send_is_idempotent_and_reads_messages(): void
    {
        $ctx = $this->context();
        $student = $ctx['student'];
        $parent = $ctx['parent'];
        $teacher = $ctx['teacher'];

        $this->actingAs($parent, 'sanctum')
            ->getJson('/api/v1/mobile/parent/children/'.$student->id.'/consultation')
            ->assertOk()
            ->assertJsonPath('data.consultation', null);

        $body = 'Kondisi putra sangat membaik';
        $this->actingAs($parent, 'sanctum')
            ->postJson('/api/v1/mobile/parent/children/'.$student->id.'/consultation', ['message' => $body])
            ->assertCreated()
            ->assertJsonPath('data.message.mine', true)
            ->assertJsonPath('data.consultation.teacher_name', $teacher->name);

        $this->actingAs($parent, 'sanctum')
            ->postJson('/api/v1/mobile/parent/children/'.$student->id.'/consultation', ['message' => $body])
            ->assertOk()
            ->assertJsonPath('data.duplicated', true);

        $this->assertSame(1, TeacherConsultationMessage::where('sender_user_id', $parent->id)->count());

        $consultation = TeacherConsultation::where('student_id', $student->id)->firstOrFail();
        TeacherConsultationMessage::create([
            'teacher_consultation_id' => $consultation->id,
            'sender_user_id' => $teacher->id,
            'body' => 'Baik, kami pantau terus.',
        ]);

        $this->actingAs($parent, 'sanctum')
            ->getJson('/api/v1/mobile/parent/children/'.$student->id.'/consultation')
            ->assertOk()
            ->assertJsonPath('data.consultation.unread_count', 1)
            ->assertJsonPath('data.messages.1.body', 'Baik, kami pantau terus.')
            ->assertJsonPath('data.messages.1.mine', false);
    }

    public function test_profile_returns_guardian_and_updates_guardian_phone(): void
    {
        $ctx = $this->context();

        $this->actingAs($ctx['parent'], 'sanctum')
            ->getJson('/api/v1/mobile/profile')
            ->assertOk()
            ->assertJsonPath('data.guardian.name', 'Ortu A')
            ->assertJsonPath('data.guardian.children_count', 2);

        $this->actingAs($ctx['parent'], 'sanctum')
            ->putJson('/api/v1/mobile/profile', [
                'name' => 'Ortu Baru',
                'phone' => '081200000099',
            ])
            ->assertOk()
            ->assertJsonPath('data.guardian.name', 'Ortu Baru')
            ->assertJsonPath('data.guardian.phone_number', '081200000099');

        $this->assertSame('081200000099', $ctx['guardian']->fresh()->phone_number);
    }

    public function test_unauthenticated_and_missing_permissions_return_json_errors(): void
    {
        $ctx = $this->context();

        $this->getJson('/api/v1/mobile/parent/children')->assertUnauthorized();

        $financeOnly = User::factory()->create(['password' => bcrypt('password123')]);
        Permission::findOrCreate('parent.finance.view', 'web');
        $financeOnly->givePermissionTo(['parent.finance.view']);

        $this->actingAs($financeOnly, 'sanctum')
            ->getJson('/api/v1/mobile/parent/children')
            ->assertForbidden();

        $childrenOnly = User::factory()->create(['password' => bcrypt('password123')]);
        Permission::findOrCreate('parent.children.view', 'web');
        $childrenOnly->givePermissionTo(['parent.children.view']);

        $this->actingAs($childrenOnly, 'sanctum')
            ->getJson('/api/v1/mobile/parent/children/'.$ctx['student']->id.'/invoices')
            ->assertForbidden();
    }
}
