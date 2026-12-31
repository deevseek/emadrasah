<?php

declare(strict_types=1);

namespace Tests\Feature\Mobile;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\ClassroomMembership;
use App\Models\GradeLevel;
use App\Models\Semester;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\StudentGrade;
use App\Models\StudentRfidCard;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AcademicModuleTest extends TestCase
{
    use RefreshDatabase;

    private function userWithPermissions(array $permissions): User
    {
        $user = User::factory()->create([
            'email' => 'guru-'.str()->random(6).'@example.test',
            'password' => bcrypt('password123'),
        ]);

        $role = Role::findOrCreate('guru-test', 'web');
        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        $role->syncPermissions($permissions);
        $user->assignRole('guru-test');

        return $user;
    }

    /**
     * @return array{AcademicYear, GradeLevel, Semester, Classroom, Student}
     */
    private function academy(): array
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
        $student = Student::create([
            'full_name' => 'Siswa A',
            'nisn' => '0000000000001',
            'nik' => '1234567890123456',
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

        return [$year, $grade, $semester, $classroom, $student];
    }

    public function test_students_list_paginates_and_filters_by_class(): void
    {
        $teacher = $this->userWithPermissions(['students.view']);
        [$year, , , $classroom, $student] = $this->academy();

        $other = Student::create([
            'full_name' => 'Siswa B',
            'nisn' => '0000000000002',
            'gender' => 'female',
            'status' => 'active',
        ]);
        ClassroomMembership::create([
            'student_id' => $other->id,
            'classroom_id' => $classroom->id,
            'academic_year_id' => $year->id,
            'status' => 'active',
            'joined_at' => '2026-07-01',
        ]);

        $this->actingAs($teacher, 'sanctum')
            ->getJson('/api/v1/mobile/students?per_page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.pagination.current_page', 1)
            ->assertJsonPath('meta.pagination.per_page', 1)
            ->assertJsonPath('meta.pagination.total', 2)
            ->assertJsonPath('meta.pagination.last_page', 2);

        $this->actingAs($teacher, 'sanctum')
            ->getJson('/api/v1/mobile/students?classroom_id='.$classroom->id)
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 2)
            ->assertJsonFragment(['full_name' => 'Siswa A']);

        $this->actingAs($teacher, 'sanctum')
            ->getJson('/api/v1/mobile/students?q=Siswa B')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 1)
            ->assertJsonPath('data.0.full_name', 'Siswa B');
    }

    public function test_sensitive_student_fields_are_masked_without_permission(): void
    {
        $teacher = $this->userWithPermissions(['students.view']);
        [, , , , $student] = $this->academy();

        $this->actingAs($teacher, 'sanctum')
            ->getJson('/api/v1/mobile/students/'.$student->id)
            ->assertOk()
            ->assertJsonPath('data.student.nis', null)
            ->assertJsonPath('data.student.address', null)
            ->assertJsonPath('data.student.phone', null);

        $admin = $this->userWithPermissions(['students.view', 'students.view-sensitive']);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/mobile/students/'.$student->id)
            ->assertOk()
            ->assertJsonPath('data.student.nis', '1234567890123456')
            ->assertJsonPath('data.student.address', null);
    }

    public function test_student_create_validation_and_duplicate_nisn(): void
    {
        $teacher = $this->userWithPermissions(['students.create']);
        [, , , , $seeded] = $this->academy();

        $this->actingAs($teacher, 'sanctum')
            ->postJson('/api/v1/mobile/students', ['gender' => 'male'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['full_name']);

        $this->actingAs($teacher, 'sanctum')
            ->postJson('/api/v1/mobile/students', [
                'full_name' => 'Siswa C',
                'nisn' => $seeded->nisn,
                'gender' => 'male',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['nisn']);

        $this->actingAs($teacher, 'sanctum')
            ->postJson('/api/v1/mobile/students', [
                'full_name' => 'Siswa C',
                'nisn' => '0000000000003',
                'gender' => 'female',
            ])
            ->assertCreated()
            ->assertJsonPath('data.full_name', 'Siswa C');
    }

    public function test_student_update_and_status_change(): void
    {
        $teacher = $this->userWithPermissions(['students.update', 'students.change-status']);
        [, , , , $student] = $this->academy();

        $this->actingAs($teacher, 'sanctum')
            ->putJson('/api/v1/mobile/students/'.$student->id, ['full_name' => 'Nama Baru'])
            ->assertOk()
            ->assertJsonPath('data.full_name', 'Nama Baru');

        $this->actingAs($teacher, 'sanctum')
            ->patchJson('/api/v1/mobile/students/'.$student->id.'/status', ['status' => 'inactive'])
            ->assertOk()
            ->assertJsonPath('data.status', 'inactive');

        $this->assertSame('inactive', $student->fresh()->status);
    }

    public function test_classroom_index_counts_members_and_members_can_be_synced_and_removed(): void
    {
        $teacher = $this->userWithPermissions(['classrooms.view', 'classrooms.manage-students']);
        [$year, , , $classroom, $student] = $this->academy();
        $newStudent = Student::create([
            'full_name' => 'Siswa Baru',
            'nisn' => '0000000000099',
            'gender' => 'male',
            'status' => 'active',
        ]);

        $this->actingAs($teacher, 'sanctum')
            ->getJson('/api/v1/mobile/classes')
            ->assertOk()
            ->assertJsonPath('data.0.display_name', 'Kelas Satu - 1-A (A)')
            ->assertJsonPath('data.0.student_count', 1)
            ->assertJsonPath('data.0.capacity', 30);

        $this->actingAs($teacher, 'sanctum')
            ->getJson('/api/v1/mobile/classes/'.$classroom->id)
            ->assertOk()
            ->assertJsonPath('data.classroom.display_name', 'Kelas Satu - 1-A (A)')
            ->assertJsonCount(1, 'data.members');

        $this->actingAs($teacher, 'sanctum')
            ->postJson('/api/v1/mobile/classes/'.$classroom->id.'/members', [
                'student_id' => $newStudent->id,
                'status' => 'active',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'active');

        $this->assertDatabaseHas('classroom_memberships', [
            'classroom_id' => $classroom->id,
            'student_id' => $newStudent->id,
            'status' => 'active',
        ]);

        $this->actingAs($teacher, 'sanctum')
            ->deleteJson('/api/v1/mobile/classes/'.$classroom->id.'/members/'.$newStudent->id)
            ->assertOk();

        $this->assertDatabaseMissing('classroom_memberships', [
            'classroom_id' => $classroom->id,
            'student_id' => $newStudent->id,
        ]);

        $this->assertSame($student->id, $student->fresh()->id);
        $this->assertSame($year->id, $year->fresh()->id);
    }

    public function test_attendance_store_is_idempotent_and_scan_rfid_records_once(): void
    {
        $teacher = $this->userWithPermissions(['academic-attendance.view', 'academic-attendance.manage']);
        [$year, , , $classroom, $student] = $this->academy();

        $payload = [
            'student_id' => $student->id,
            'classroom_id' => $classroom->id,
            'attendance_date' => '2026-11-01',
            'status' => 'present',
        ];

        $this->actingAs($teacher, 'sanctum')
            ->postJson('/api/v1/mobile/attendance', $payload)
            ->assertCreated()
            ->assertJsonPath('data.created', true)
            ->assertJsonPath('data.attendance.status', 'present');

        $this->actingAs($teacher, 'sanctum')
            ->postJson('/api/v1/mobile/attendance', $payload)
            ->assertOk()
            ->assertJsonPath('data.created', false)
            ->assertJsonPath('data.attendance.status', 'present');

        $this->assertSame(1, StudentAttendance::where('student_id', $student->id)
            ->whereDate('attendance_date', '2026-11-01')->count());

        $this->actingAs($teacher, 'sanctum')
            ->postJson('/api/v1/mobile/attendance', array_merge($payload, ['status' => 'sick']))
            ->assertOk()
            ->assertJsonPath('data.attendance.status', 'sick');

        $this->assertSame(1, StudentAttendance::where('student_id', $student->id)
            ->whereDate('attendance_date', '2026-11-01')->count());
        $this->assertSame('sick', StudentAttendance::where('student_id', $student->id)->first()?->status?->value);
        $this->assertSame($year->id, (int) StudentAttendance::where('student_id', $student->id)->value('academic_year_id'));

        StudentRfidCard::create([
            'student_id' => $student->id,
            'uid' => 'A1B2C3D4',
            'is_active' => true,
        ]);

        $this->actingAs($teacher, 'sanctum')
            ->postJson('/api/v1/mobile/attendance/scan', [
                'rfid_uid' => 'a1-b2-c3-d4',
                'attendance_date' => '2026-11-02',
            ])
            ->assertCreated()
            ->assertJsonPath('data.created', true)
            ->assertJsonPath('data.student_name', 'Siswa A');

        $this->actingAs($teacher, 'sanctum')
            ->postJson('/api/v1/mobile/attendance/scan', [
                'rfid_uid' => 'A1B2C3D4',
                'attendance_date' => '2026-11-02',
            ])
            ->assertOk()
            ->assertJsonPath('data.created', false);

        $this->assertSame(1, StudentAttendance::where('student_id', $student->id)
            ->whereDate('attendance_date', '2026-11-02')->count());
    }

    public function test_attendance_scan_rejects_unknown_card_and_invalid_status(): void
    {
        $teacher = $this->userWithPermissions(['academic-attendance.manage']);
        [, , , , $student] = $this->academy();

        $this->actingAs($teacher, 'sanctum')
            ->postJson('/api/v1/mobile/attendance/scan', ['rfid_uid' => 'ZZZZ'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'RFID_CARD_NOT_FOUND');

        $this->actingAs($teacher, 'sanctum')
            ->postJson('/api/v1/mobile/attendance', [
                'student_id' => $student->id,
                'classroom_id' => 1,
                'attendance_date' => '2026-11-01',
                'status' => 'sudah',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['status']);
    }

    public function test_grades_store_multiple_scores_and_list_them(): void
    {
        $teacher = $this->userWithPermissions(['academic-grades.view', 'academic-grades.manage']);
        [$year, , $semester, $classroom, $student] = $this->academy();
        $subject = \App\Models\AcademicSubject::create([
            'code' => 'MAT',
            'name' => 'Matematika',
        ]);

        $this->actingAs($teacher, 'sanctum')
            ->postJson('/api/v1/mobile/grades', [
                'classroom_id' => $classroom->id,
                'semester_id' => $semester->id,
                'academic_subject_id' => $subject->id,
                'scores' => [
                    ['student_id' => $student->id, 'score' => 85],
                    ['student_id' => $student->id, 'score' => 90, 'notes' => 'Ujian'],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.saved', 2);

        $this->assertSame(1, StudentGrade::where('student_id', $student->id)
            ->where('academic_subject_id', $subject->id)->count());

        $this->actingAs($teacher, 'sanctum')
            ->getJson('/api/v1/mobile/grades?classroom_id='.$classroom->id)
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 1)
            ->assertJsonPath('data.0.score', 90)
            ->assertJsonPath('data.0.subject_name', 'Matematika');

        $this->actingAs($teacher, 'sanctum')
            ->postJson('/api/v1/mobile/grades', [
                'classroom_id' => $classroom->id,
                'semester_id' => $semester->id,
                'academic_subject_id' => $subject->id,
                'scores' => [['student_id' => $student->id, 'score' => 120]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('scores.0.score');
    }

    public function test_unauthenticated_and_permission_denied_return_json_errors(): void
    {
        [$year, , , $classroom, $student] = $this->academy();

        $this->getJson('/api/v1/mobile/students')->assertUnauthorized();
        $this->getJson('/api/v1/mobile/attendance')->assertUnauthorized();

        $noPermission = User::factory()->create(['password' => bcrypt('password123')]);
        $this->actingAs($noPermission, 'sanctum')
            ->postJson('/api/v1/mobile/students', ['full_name' => 'X', 'gender' => 'male'])
            ->assertForbidden();

        $viewer = $this->userWithPermissions(['students.view']);
        $this->actingAs($viewer, 'sanctum')
            ->postJson('/api/v1/mobile/students', ['full_name' => 'X', 'gender' => 'male'])
            ->assertForbidden();

        $this->assertSame(1, Student::count());
        $this->assertSame($classroom->id, (int) $classroom->fresh()->id);
    }
}