<?php

declare(strict_types=1);

namespace Tests\Feature\Mobile;

use App\Models\AcademicSubject;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\ClassroomMembership;
use App\Models\GradeLevel;
use App\Models\GuardianProfile;
use App\Models\LessonSchedule;
use App\Models\Personnel;
use App\Models\Semester;
use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\StudentGrade;
use App\Models\TeacherConsultation;
use App\Models\TeacherConsultationMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class AcademicAdvancedTest extends TestCase
{
    use RefreshDatabase;

    private function userWith(array $permissions): User
    {
        $user = User::factory()->create([
            'email' => 'user-'.Str::random(8).'@example.test',
            'password' => bcrypt('password123'),
        ]);
        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        $user->givePermissionTo($permissions);

        return $user;
    }

    private function grant(User $user, array $permissions): User
    {
        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        $user->givePermissionTo($permissions);

        return $user;
    }

    /**
     * @return array{AcademicYear, GradeLevel, Semester, Classroom, AcademicSubject, User, Personnel, array}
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
        $subject = AcademicSubject::create([
            'code' => 'MAT',
            'name' => 'Matematika',
            'sort_order' => 1,
        ]);

        $teacher = User::factory()->create([
            'email' => 'guru-'.Str::random(6).'@example.test',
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

        $students = collect(['Siswa A', 'Siswa B', 'Siswa C'])->map(function (string $name, int $index) use ($year, $classroom) {
            $student = Student::create([
                'full_name' => $name,
                'nisn' => '00000000000'.($index + 1),
                'gender' => $index % 2 === 0 ? 'male' : 'female',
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
        })->all();

        return [$year, $grade, $semester, $classroom, $subject, $teacher, $personnel, $students];
    }

    private function schedule(
        Classroom $classroom,
        Semester $semester,
        AcademicSubject $subject,
        Personnel $personnel,
        int $day,
        string $start,
        string $end,
        bool $active = true,
    ): LessonSchedule {
        return LessonSchedule::create([
            'academic_year_id' => $semester->academic_year_id,
            'semester_id' => $semester->id,
            'classroom_id' => $classroom->id,
            'academic_subject_id' => $subject->id,
            'personnel_id' => $personnel->id,
            'day_of_week' => $day,
            'start_time' => $start.':00',
            'end_time' => $end.':00',
            'active' => $active,
        ]);
    }

    private function journalPayload(
        int $yearId,
        int $semesterId,
        Classroom $classroom,
        AcademicSubject $subject,
        string $date,
        string $lessonNumber = '3',
        array $attendances = [],
    ): array {
        $payload = [
            'academic_year_id' => $yearId,
            'semester_id' => $semesterId,
            'classroom_id' => $classroom->id,
            'academic_subject_id' => $subject->id,
            'journal_date' => $date,
            'lesson_number' => $lessonNumber,
            'topic' => 'Bahasa Indonesia',
            'learning_method' => 'Diskusi',
            'notes' => 'Catatan',
        ];
        if ($attendances !== []) {
            $payload['attendances'] = $attendances;
        }

        return $payload;
    }

    private function openingAttendances(array $students): array
    {
        return collect($students)->map(fn (Student $student) => [
            'student_id' => $student->id,
            'status' => 'present',
        ])->all();
    }

    public function test_academic_subjects_list_filter_detail_create_update_and_deactivate(): void
    {
        $admin = $this->userWith(['academic-subjects.view', 'academic-subjects.manage']);
        $this->academy();

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/mobile/academic-subjects')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 1)
            ->assertJsonPath('data.0.code', 'MAT');

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/mobile/academic-subjects?is_active=0')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 0);

        $created = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/mobile/academic-subjects', [
                'code' => 'BIN',
                'name' => 'Bahasa Indonesia',
                'sort_order' => 2,
            ])
            ->assertCreated()
            ->json('data.subject');

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/mobile/academic-subjects', [
                'code' => 'MAT',
                'name' => 'Matematika',
                'sort_order' => 1,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/v1/mobile/academic-subjects/'.$created['id'], [
                'code' => 'BIN',
                'name' => 'Bahasa Indonesia',
                'sort_order' => 2,
                'is_active' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.subject.name', 'Bahasa Indonesia');

        $this->actingAs($admin, 'sanctum')
            ->patchJson('/api/v1/mobile/academic-subjects/1/deactivate')
            ->assertOk()
            ->assertJsonPath('data.subject.is_active', false);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/mobile/academic-subjects')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 2);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/mobile/academic-subjects?is_active=1')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 1);
    }

    public function test_academic_subject_requires_permission_and_authentication(): void
    {
        $this->academy();

        $this->getJson('/api/v1/mobile/academic-subjects')->assertUnauthorized();

        $viewer = $this->userWith(['academic-subjects.view']);
        $this->actingAs($viewer, 'sanctum')
            ->postJson('/api/v1/mobile/academic-subjects', ['name' => 'X', 'sort_order' => 1])
            ->assertForbidden();

        $this->actingAs($viewer, 'sanctum')
            ->patchJson('/api/v1/mobile/academic-subjects/1/deactivate')
            ->assertForbidden();
    }

    public function test_lesson_schedule_list_filters_today_and_conflict_validation(): void
    {
        [$year, , $semester, $classroom, $subject, $teacher, $personnel] = $this->academy();
        $this->grant($teacher, ['lesson-schedules.view']);
        $admin = $this->userWith([
            'lesson-schedules.view',
            'lesson-schedules.manage',
            'teaching-journals.manage',
            'teaching-journals.view-all',
        ]);

        $this->schedule($classroom, $semester, $subject, $personnel, 1, '07:00', '07:45');
        $this->schedule($classroom, $semester, $subject, $personnel, 1, '08:00', '08:45');

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/mobile/schedules?classroom_id='.$classroom->id)
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 2)
            ->assertJsonPath('data.0.start_time', '07:00');

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/mobile/schedules?personnel_id='.$personnel->id.'&day_of_week=1')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 2);

        $this->actingAs($teacher, 'sanctum')
            ->getJson('/api/v1/mobile/schedules')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 2)
            ->assertJsonPath('data.0.teacher_name', 'Guru Wali');

        $otherPersonnel = Personnel::create([
            'full_name' => 'Guru Lain',
            'gender' => 'female',
            'employment_status' => 'pegawai',
            'position' => 'Guru',
            'is_active' => true,
        ]);
        $this->schedule($classroom, $semester, $subject, $otherPersonnel, 2, '09:00', '09:45');

        $this->actingAs($teacher, 'sanctum')
            ->getJson('/api/v1/mobile/schedules')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 2);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/mobile/schedules', [
                'academic_year_id' => $year->id,
                'semester_id' => $semester->id,
                'classroom_id' => $classroom->id,
                'academic_subject_id' => $subject->id,
                'personnel_id' => $personnel->id,
                'day_of_week' => 1,
                'start_time' => '07:30',
                'end_time' => '08:00',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('start_time');

        $created = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/mobile/schedules', [
                'academic_year_id' => $year->id,
                'semester_id' => $semester->id,
                'classroom_id' => $classroom->id,
                'academic_subject_id' => $subject->id,
                'personnel_id' => $personnel->id,
                'day_of_week' => 1,
                'start_time' => '09:00',
                'end_time' => '09:45',
            ])
            ->assertCreated()
            ->json('data');

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/mobile/schedules/today?classroom_id='.$classroom->id)
            ->assertOk()
            ->assertJsonPath('data.classroom_id', $classroom->id);

        $this->actingAs($admin, 'sanctum')
            ->patchJson('/api/v1/mobile/schedules/'.$created['id'].'/deactivate')
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->assertSame(0, LessonSchedule::where('id', $created['id'])->where('active', true)->count());
        $this->assertSame($year->id, (int) $year->fresh()->id);
    }

    public function test_lesson_schedule_today_current_and_next_and_teacher_isolation(): void
    {
        [$year, , $semester, $classroom, $subject, $teacher, $personnel] = $this->academy();
        $this->grant($teacher, ['lesson-schedules.view']);
        $first = $this->schedule($classroom, $semester, $subject, $personnel, 1, '07:00', '07:45');
        $second = $this->schedule($classroom, $semester, $subject, $personnel, 1, '08:00', '08:45');

        $otherTeacher = User::factory()->create(['password' => bcrypt('password123')]);
        $otherPersonnel = Personnel::create([
            'full_name' => 'Guru Lain',
            'gender' => 'female',
            'employment_status' => 'pegawai',
            'position' => 'Guru',
            'user_id' => $otherTeacher->id,
            'is_active' => true,
        ]);
        $this->grant($otherTeacher, ['lesson-schedules.view']);
        $this->schedule($classroom, $semester, $subject, $otherPersonnel, 1, '10:00', '10:45');

        $this->actingAs($teacher, 'sanctum')
            ->getJson('/api/v1/mobile/schedules')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 2)
            ->assertJsonPath('data.0.personnel_id', $personnel->id);

        $this->actingAs($otherTeacher, 'sanctum')
            ->getJson('/api/v1/mobile/schedules')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 1)
            ->assertJsonPath('data.0.personnel_id', $otherPersonnel->id);

        $this->actingAs($otherTeacher, 'sanctum')
            ->getJson('/api/v1/mobile/schedules/today?classroom_id='.$classroom->id)
            ->assertOk();

        $this->actingAs($teacher, 'sanctum')
            ->getJson('/api/v1/mobile/schedules/today?classroom_id='.$classroom->id)
            ->assertOk();

        $this->travelTo('2026-11-02 07:20:00');
        $this->actingAs($teacher, 'sanctum')
            ->getJson('/api/v1/mobile/schedules/today?classroom_id='.$classroom->id)
            ->assertOk()
            ->assertJsonPath('data.current.id', $first->id)
            ->assertJsonPath('data.next.id', $second->id)
            ->assertJsonCount(2, 'data.timeline')
            ->assertJsonPath('data.timeline.1.personnel_id', $personnel->id);
    }

    public function test_lesson_schedule_requires_permission_and_management_scope(): void
    {
        [$year, , $semester, $classroom, $subject, $teacher, $personnel] = $this->academy();
        $this->schedule($classroom, $semester, $subject, $personnel, 1, '07:00', '07:45');

        $this->getJson('/api/v1/mobile/schedules')->assertUnauthorized();

        $manager = $this->userWith([
            'lesson-schedules.manage',
            'teaching-journals.manage',
            'teaching-journals.view-all',
        ]);

        $this->actingAs($manager, 'sanctum')
            ->postJson('/api/v1/mobile/schedules', [
                'academic_year_id' => $year->id,
                'semester_id' => $semester->id,
                'classroom_id' => $classroom->id,
                'academic_subject_id' => $subject->id,
                'personnel_id' => $personnel->id,
                'day_of_week' => 3,
                'start_time' => '10:00',
                'end_time' => '10:45',
            ])
            ->assertCreated();

        $this->actingAs($teacher, 'sanctum')
            ->postJson('/api/v1/mobile/schedules', [
                'academic_year_id' => $year->id,
                'semester_id' => $semester->id,
                'classroom_id' => $classroom->id,
                'academic_subject_id' => $subject->id,
                'personnel_id' => $personnel->id,
                'day_of_week' => 4,
                'start_time' => '10:00',
                'end_time' => '10:45',
            ])
            ->assertForbidden();
    }

    public function test_teaching_journal_crud_attachment_download_and_teacher_scoping(): void
    {
        [$year, , $semester, $classroom, $subject, $teacher, $personnel, $students] = $this->academy();
        $this->grant($teacher, ['teaching-journals.view', 'teaching-journals.manage']);
        $this->schedule($classroom, $semester, $subject, $personnel, 1, '07:00', '07:45');

        $otherTeacher = User::factory()->create(['password' => bcrypt('password123')]);
        $otherPersonnel = Personnel::create([
            'full_name' => 'Guru Lain',
            'gender' => 'female',
            'employment_status' => 'pegawai',
            'position' => 'Guru',
            'is_active' => true,
        ]);
        $this->grant($otherTeacher, ['teaching-journals.view', 'teaching-journals.manage']);
        Personnel::create([
            'full_name' => 'Guru Lain Akun',
            'gender' => 'female',
            'employment_status' => 'pegawai',
            'position' => 'Guru',
            'user_id' => $otherTeacher->id,
            'is_active' => true,
        ]);

        $opening = $this->journalPayload(
            $year->id,
            $semester->id,
            $classroom,
            $subject,
            '2026-11-02',
            '1-2',
            $this->openingAttendances($students),
        );

        $this->actingAs($teacher, 'sanctum')
            ->postJson('/api/v1/mobile/teaching-journals', $opening)
            ->assertCreated()
            ->assertJsonPath('data.attendances_count', 3)
            ->assertJsonPath('data.attendance_summary.present', 3);

        $journalId = (int) $this->actingAs($teacher, 'sanctum')
            ->getJson('/api/v1/mobile/teaching-journals')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 1)
            ->json('data.0.id');

        $this->actingAs($otherTeacher, 'sanctum')
            ->getJson('/api/v1/mobile/teaching-journals')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 0);

        $this->actingAs($otherTeacher, 'sanctum')
            ->getJson('/api/v1/mobile/teaching-journals/'.$journalId)
            ->assertForbidden();

        $this->actingAs($otherTeacher, 'sanctum')
            ->putJson('/api/v1/mobile/teaching-journals/'.$journalId, ['topic' => 'Diubah'])
            ->assertForbidden();

        $this->actingAs($teacher, 'sanctum')
            ->getJson('/api/v1/mobile/teaching-journals/'.$journalId)
            ->assertOk()
            ->assertJsonPath('data.id', $journalId)
            ->assertJsonPath('data.attendances_count', 3)
            ->assertJsonPath('data.attendance_summary.present', 3)
            ->assertJsonCount(3, 'data.attendances');

        $this->actingAs($teacher, 'sanctum')
            ->putJson('/api/v1/mobile/teaching-journals/'.$journalId, [
                'academic_year_id' => $year->id,
                'semester_id' => $semester->id,
                'classroom_id' => $classroom->id,
                'academic_subject_id' => $subject->id,
                'journal_date' => '2026-11-02',
                'lesson_number' => '1-2',
                'topic' => 'Bahasa Indonesia - Revisi',
                'learning_method' => 'Diskusi',
                'attendances' => $this->openingAttendances($students),
            ])
            ->assertOk()
            ->assertJsonPath('data.topic', 'Bahasa Indonesia - Revisi');

        $upload = $this->actingAs($teacher, 'sanctum')->post(
            '/api/v1/mobile/teaching-journals/'.$journalId.'/attachments',
            ['files' => [UploadedFile::fake()->create('lembar.pdf', 100, 'application/pdf')]],
        );
        $upload->assertCreated();
        $attachmentId = (int) $upload->json('data.attachments.0.id');

        $this->actingAs($teacher, 'sanctum')
            ->getJson('/api/v1/mobile/teaching-journals/'.$journalId)
            ->assertOk()
            ->assertJsonPath('data.attachments_count', 1)
            ->assertJsonPath('data.attachments.0.original_name', 'lembar.pdf')
            ->assertJsonPath('data.attachments.0.download_url', fn ($url) => str_contains($url, '/download'));

        $download = $this->actingAs($teacher, 'sanctum')
            ->get('/api/v1/mobile/teaching-journals/'.$journalId.'/attachments/'.$attachmentId.'/download');
        $download->assertOk();
        $this->assertNotSame('', $download->getContent());

        $this->actingAs($otherTeacher, 'sanctum')
            ->get('/api/v1/mobile/teaching-journals/'.$journalId.'/attachments/'.$attachmentId.'/download')
            ->assertForbidden();

        $this->actingAs($teacher, 'sanctum')
            ->deleteJson('/api/v1/mobile/teaching-journals/'.$journalId)
            ->assertOk();

        $this->assertDatabaseMissing('teaching_journals', ['id' => $journalId]);
    }

    public function test_teaching_journal_requires_assignment_and_complete_roster(): void
    {
        [$year, , $semester, $classroom, $subject, $teacher, $personnel, $students] = $this->academy();
        $this->grant($teacher, ['teaching-journals.view', 'teaching-journals.manage']);
        $this->schedule($classroom, $semester, $subject, $personnel, 1, '07:00', '07:45');

        $incomplete = $this->journalPayload(
            $year->id,
            $semester->id,
            $classroom,
            $subject,
            '2026-11-03',
            '1-2',
            [['student_id' => $students[0]->id, 'status' => 'present']],
        );

        $this->actingAs($teacher, 'sanctum')
            ->postJson('/api/v1/mobile/teaching-journals', $incomplete)
            ->assertStatus(422)
            ->assertJsonValidationErrors('attendances');

        $this->actingAs($teacher, 'sanctum')
            ->postJson('/api/v1/mobile/teaching-journals', $this->journalPayload(
                $year->id,
                $semester->id,
                $classroom,
                $subject,
                '2026-11-03',
                '1-2',
                $this->openingAttendances($students),
            ))
            ->assertCreated();

        $otherTeacher = User::factory()->create(['password' => bcrypt('password123')]);
        $otherPersonnel = Personnel::create([
            'full_name' => 'Guru Lain',
            'gender' => 'female',
            'employment_status' => 'pegawai',
            'position' => 'Guru',
            'is_active' => true,
        ]);
        $this->grant($otherTeacher, ['teaching-journals.view', 'teaching-journals.manage']);

        $this->actingAs($otherTeacher, 'sanctum')
            ->postJson('/api/v1/mobile/teaching-journals', $this->journalPayload(
                $year->id,
                $semester->id,
                $classroom,
                $subject,
                '2026-11-04',
                '3',
            ))
            ->assertForbidden();
    }

    public function test_grades_list_store_update_is_idempotent_and_parent_is_denied(): void
    {
        [, , $semester, $classroom, $subject, $teacher, , $students] = $this->academy();
        $this->grant($teacher, ['academic-grades.view', 'academic-grades.manage']);

        $payload = [
            'classroom_id' => $classroom->id,
            'semester_id' => $semester->id,
            'academic_subject_id' => $subject->id,
            'scores' => [
                ['student_id' => $students[0]->id, 'score' => 80],
                ['student_id' => $students[1]->id, 'score' => 90],
            ],
        ];

        $this->actingAs($teacher, 'sanctum')
            ->postJson('/api/v1/mobile/grades', $payload)
            ->assertCreated()
            ->assertJsonPath('data.saved', 2);

        $this->actingAs($teacher, 'sanctum')
            ->postJson('/api/v1/mobile/grades', array_merge($payload, [
                'scores' => [['student_id' => $students[0]->id, 'score' => 85]],
            ]))
            ->assertCreated()
            ->assertJsonPath('data.saved', 1);

        $this->assertSame(2, StudentGrade::where('academic_subject_id', $subject->id)->count());
        $this->assertSame(85.0, (float) StudentGrade::where('student_id', $students[0]->id)->value('score'));

        $this->actingAs($teacher, 'sanctum')
            ->getJson('/api/v1/mobile/grades?student_id='.$students[0]->id)
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 1)
            ->assertJsonPath('data.0.score', 85);

        $this->actingAs($teacher, 'sanctum')
            ->getJson('/api/v1/mobile/grades?classroom_id='.$classroom->id.'&academic_subject_id='.$subject->id)
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 2);

        $parent = $this->userWith(['parent.children.view']);
        $this->actingAs($parent, 'sanctum')
            ->getJson('/api/v1/mobile/grades')
            ->assertForbidden();
    }

    public function test_teacher_consultation_list_show_reply_increment_and_isolation(): void
    {
        [, , , $classroom, , $teacher, , $students] = $this->academy();
        $this->grant($teacher, ['consultations.reply']);
        $parent = User::factory()->create(['password' => bcrypt('password123')]);
        $guardian = GuardianProfile::create([
            'user_id' => $parent->id,
            'name' => 'Ortu A',
            'phone_number' => '081200000001',
            'relationship' => 'ayah',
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

        $consultation = TeacherConsultation::create([
            'teacher_user_id' => $teacher->id,
            'guardian_id' => $guardian->id,
            'student_id' => $students[0]->id,
            'classroom_id' => $classroom->id,
        ]);
        $guardianMessage = TeacherConsultationMessage::create([
            'teacher_consultation_id' => $consultation->id,
            'sender_user_id' => $parent->id,
            'body' => 'Mohon informasi jadwal anak.',
        ]);
        TeacherConsultationMessage::create([
            'teacher_consultation_id' => $consultation->id,
            'sender_user_id' => $teacher->id,
            'body' => 'Baik, kami infokan.',
        ]);

        $this->getJson('/api/v1/mobile/consultations')->assertUnauthorized();

        $otherTeacher = $this->userWith(['consultations.reply']);
        $this->actingAs($otherTeacher, 'sanctum')
            ->getJson('/api/v1/mobile/consultations')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 0);

        $this->actingAs($teacher, 'sanctum')
            ->getJson('/api/v1/mobile/consultations')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 1)
            ->assertJsonPath('data.0.unread_count', 1);

        $this->actingAs($teacher, 'sanctum')
            ->getJson('/api/v1/mobile/consultations/'.$consultation->id)
            ->assertOk()
            ->assertJsonPath('data.consultation.unread_count', 0)
            ->assertJsonCount(2, 'data.messages');

        $this->assertNotNull($guardianMessage->fresh()->read_at);

        $this->actingAs($teacher, 'sanctum')
            ->postJson('/api/v1/mobile/consultations/'.$consultation->id.'/messages', ['message' => 'Jadwal ini dikirimkan.'])
            ->assertCreated()
            ->assertJsonPath('data.message.mine', true)
            ->assertJsonPath('data.duplicated', false);

        $this->actingAs($teacher, 'sanctum')
            ->postJson('/api/v1/mobile/consultations/'.$consultation->id.'/messages', ['message' => 'Jadwal ini dikirimkan.'])
            ->assertOk()
            ->assertJsonPath('data.duplicated', true);

        $this->assertSame(3, TeacherConsultationMessage::where('teacher_consultation_id', $consultation->id)->count());

        $lastId = (int) TeacherConsultationMessage::where('teacher_consultation_id', $consultation->id)->max('id');
        $this->actingAs($teacher, 'sanctum')
            ->getJson('/api/v1/mobile/consultations/'.$consultation->id.'/messages?after='.$lastId)
            ->assertOk()
            ->assertJsonCount(0, 'data.messages');

        $this->actingAs($teacher, 'sanctum')
            ->getJson('/api/v1/mobile/consultations/'.$consultation->id.'/messages?after=0')
            ->assertOk()
            ->assertJsonCount(3, 'data.messages');

        $this->actingAs($otherTeacher, 'sanctum')
            ->getJson('/api/v1/mobile/consultations/'.$consultation->id)
            ->assertNotFound();

        $this->actingAs($teacher, 'sanctum')
            ->getJson('/api/v1/mobile/consultations/'.$consultation->id.'/messages?after=999999')
            ->assertOk()
            ->assertJsonCount(0, 'data.messages');
    }

    public function test_promotion_preview_process_is_idempotent_and_history_available(): void
    {
        [$year, , $semester, $classroom, $subject, $teacher, $personnel, $students] = $this->academy();
        $targetYear = AcademicYear::create([
            'name' => '2027/2028',
            'starts_at' => '2027-07-01',
            'ends_at' => '2028-06-30',
            'is_active' => false,
        ]);
        $grade2 = GradeLevel::create(['number' => 2, 'name' => 'Kelas Dua', 'roman_label' => 'II', 'sort_order' => 2]);
        $target = Classroom::create([
            'academic_year_id' => $targetYear->id,
            'grade_level_id' => $grade2->id,
            'code' => '2-A',
            'name' => 'A',
            'capacity' => 30,
        ]);

        $manager = $this->userWith(['classrooms.promote']);
        $plans = collect($students)->mapWithKeys(fn (Student $student) => [
            $student->id => ['action' => 'promote', 'target_classroom_id' => $target->id],
        ])->all();

        $batchId = (int) $this->actingAs($manager, 'sanctum')
            ->postJson('/api/v1/mobile/promotions/preview', [
                'source_academic_year_id' => $year->id,
                'target_academic_year_id' => $targetYear->id,
                'plans' => $plans,
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'previewed')
            ->assertJsonPath('data.ready_rows', 3)
            ->assertJsonPath('data.excluded_rows', 0)
            ->json('data.id');

        $this->actingAs($manager, 'sanctum')
            ->getJson('/api/v1/mobile/promotions/'.$batchId)
            ->assertOk()
            ->assertJsonPath('data.id', $batchId)
            ->assertJsonCount(3, 'data.rows');

        $this->actingAs($manager, 'sanctum')
            ->postJson('/api/v1/mobile/promotions/'.$batchId.'/process', ['confirmation' => true])
            ->assertOk()
            ->assertJsonPath('data.replayed', false)
            ->assertJsonPath('data.batch.status', 'completed')
            ->assertJsonPath('data.batch.processed_rows', 3);

        $this->actingAs($manager, 'sanctum')
            ->postJson('/api/v1/mobile/promotions/'.$batchId.'/process', ['confirmation' => true])
            ->assertOk()
            ->assertJsonPath('data.replayed', true)
            ->assertJsonPath('data.batch.status', 'completed');

        foreach ($students as $student) {
            $this->assertSame(1, ClassroomMembership::where('student_id', $student->id)
                ->where('academic_year_id', $targetYear->id)
                ->where('classroom_id', $target->id)
                ->where('status', 'active')
                ->count());
            $source = ClassroomMembership::where('student_id', $student->id)
                ->where('academic_year_id', $year->id)
                ->where('classroom_id', $classroom->id)
                ->first();
            $this->assertSame('completed', $source?->status);
            $this->assertNotNull($source?->left_at);
        }

        $this->actingAs($manager, 'sanctum')
            ->getJson('/api/v1/mobile/promotions')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 1)
            ->assertJsonPath('data.0.id', $batchId);

        $this->actingAs($manager, 'sanctum')
            ->postJson('/api/v1/mobile/promotions/'.$batchId.'/process', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('confirmation');
    }

    public function test_promotion_preview_with_warnings_cannot_process_and_permission_is_enforced(): void
    {
        [$year, , $semester, $classroom, $subject, $teacher, $personnel, $students] = $this->academy();
        $targetYear = AcademicYear::create([
            'name' => '2027/2028',
            'starts_at' => '2027-07-01',
            'ends_at' => '2028-06-30',
            'is_active' => false,
        ]);
        $grade2 = GradeLevel::create(['number' => 2, 'name' => 'Kelas Dua', 'roman_label' => 'II', 'sort_order' => 2]);
        Classroom::create([
            'academic_year_id' => $targetYear->id,
            'grade_level_id' => $grade2->id,
            'code' => '2-A',
            'name' => 'A',
        ]);

        $manager = $this->userWith(['classrooms.promote']);
        $batchId = (int) $this->actingAs($manager, 'sanctum')
            ->postJson('/api/v1/mobile/promotions/preview', [
                'source_academic_year_id' => $year->id,
                'target_academic_year_id' => $targetYear->id,
            ])
            ->assertCreated()
            ->assertJsonPath('data.ready_rows', 0)
            ->assertJsonPath('data.excluded_rows', 3)
            ->json('data.id');

        $this->actingAs($manager, 'sanctum')
            ->postJson('/api/v1/mobile/promotions/'.$batchId.'/process', ['confirmation' => true])
            ->assertStatus(422)
            ->assertJsonValidationErrors('batch');

        $this->assertSame(3, ClassroomMembership::where('academic_year_id', $year->id)->where('status', 'active')->count());

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/mobile/promotions')->assertUnauthorized();
        $plain = User::factory()->create(['password' => bcrypt('password123')]);
        $this->actingAs($plain, 'sanctum')
            ->getJson('/api/v1/mobile/promotions')
            ->assertForbidden();
    }

    public function test_academic_report_aggregates_and_exports_csv_xlsx_pdf(): void
    {
        [$year, , $semester, $classroom, $subject, $teacher, $personnel, $students] = $this->academy();
        $this->grant($teacher, [
            'academic-grades.view',
            'academic-grades.manage',
            'academic-attendance.manage',
            'teaching-journals.view',
            'teaching-journals.manage',
        ]);
        $this->schedule($classroom, $semester, $subject, $personnel, 1, '07:00', '07:45');

        $admin = $this->userWith(['academic-reports.view', 'teaching-journals.view-all']);

        foreach ($students as $index => $student) {
            $score = 90 - $index * 5;
            $this->actingAs($teacher, 'sanctum')
                ->postJson('/api/v1/mobile/grades', [
                    'classroom_id' => $classroom->id,
                    'semester_id' => $semester->id,
                    'academic_subject_id' => $subject->id,
                    'scores' => [['student_id' => $student->id, 'score' => $score]],
                ])
                ->assertCreated();
        }

        $this->actingAs($teacher, 'sanctum')
            ->postJson('/api/v1/mobile/attendance', [
                'student_id' => $students[0]->id,
                'classroom_id' => $classroom->id,
                'attendance_date' => '2026-11-02',
                'status' => 'present',
            ])
            ->assertCreated();

        $this->actingAs($teacher, 'sanctum')
            ->postJson('/api/v1/mobile/teaching-journals', $this->journalPayload(
                $year->id,
                $semester->id,
                $classroom,
                $subject,
                '2026-11-02',
                '3',
            ))
            ->assertCreated();

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/mobile/academic/reports?classroom_id='.$classroom->id)
            ->assertOk()
            ->assertJsonPath('data.summary.classes', 1)
            ->assertJsonPath('data.summary.grade_records', 3)
            ->assertJsonPath('data.summary.attendance_records', 1)
            ->assertJsonPath('data.summary.journals', 1)
            ->assertJsonPath('data.classes.0.grades.total', 3)
            ->assertJsonPath('data.classes.0.journals.total', 1);

        $this->actingAs($admin, 'sanctum')
            ->get('/api/v1/mobile/academic/reports/export?classroom_id='.$classroom->id)
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $this->actingAs($admin, 'sanctum')
            ->get('/api/v1/mobile/academic/reports/export/attendance?classroom_id='.$classroom->id.'&month=2026-11')
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $this->actingAs($admin, 'sanctum')
            ->get('/api/v1/mobile/academic/reports/export/journals/pdf?classroom_id='.$classroom->id)
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->actingAs($admin, 'sanctum')
            ->get('/api/v1/mobile/academic/reports/export/journals/docx?classroom_id='.$classroom->id)
            ->assertStatus(422);

        $teacherWithoutAccess = $this->userWith(['academic-reports.view']);
        Personnel::create([
            'full_name' => 'Guru Tanpa Rapor',
            'gender' => 'male',
            'employment_status' => 'pegawai',
            'position' => 'Guru',
            'user_id' => $teacherWithoutAccess->id,
            'is_active' => true,
        ]);
        $this->actingAs($teacherWithoutAccess, 'sanctum')
            ->get('/api/v1/mobile/academic/reports/export/attendance?classroom_id='.$classroom->id.'&month=2026-11')
            ->assertForbidden();

        $this->actingAs($teacherWithoutAccess, 'sanctum')
            ->getJson('/api/v1/mobile/academic/reports?classroom_id='.$classroom->id)
            ->assertForbidden();

        $this->actingAs($teacherWithoutAccess, 'sanctum')
            ->getJson('/api/v1/mobile/academic/reports')
            ->assertOk()
            ->assertJsonPath('data.summary.classes', 0);
    }

    public function test_parent_cannot_read_academic_grades_journals_or_reports(): void
    {
        [$year, , $semester, $classroom, $subject, $teacher, $personnel] = $this->academy();
        $this->grant($teacher, [
            'teaching-journals.view',
            'teaching-journals.manage',
        ]);
        $this->schedule($classroom, $semester, $subject, $personnel, 1, '07:00', '07:45');

        $parent = $this->userWith(['parent.children.view']);
        foreach (['/api/v1/mobile/grades', '/api/v1/mobile/teaching-journals', '/api/v1/mobile/academic/reports'] as $uri) {
            $this->actingAs($parent, 'sanctum')
                ->getJson($uri)
                ->assertForbidden();
        }

        $this->actingAs($teacher, 'sanctum')
            ->postJson('/api/v1/mobile/teaching-journals', $this->journalPayload(
                $year->id,
                $semester->id,
                $classroom,
                $subject,
                '2026-11-05',
                '3',
            ))
            ->assertCreated();
    }
}