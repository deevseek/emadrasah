<?php

namespace Tests\Feature\Mobile;

use App\Http\Controllers\Personnel\PersonnelController;
use App\Http\Controllers\Students\StudentController;
use App\Models\{Personnel, Student, User};
use App\Services\Personnel\PersonnelExportService;
use App\Services\Personnel\SimpleXlsxService;
use App\Services\Students\StudentExportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class ExportMobileTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_export(): void
    {
        $this->getJson('/api/v1/mobile/exports/students')->assertUnauthorized();
        $this->getJson('/api/v1/mobile/exports/personnel')->assertUnauthorized();
    }

    public function test_user_without_permission_cannot_export(): void
    {
        $member = User::factory()->create(['is_active' => true, 'must_change_password' => false]);

        $this->actingAs($member)
            ->getJson('/api/v1/mobile/exports/students')
            ->assertForbidden();

        $this->actingAs($member)
            ->getJson('/api/v1/mobile/exports/personnel')
            ->assertForbidden();
    }

    public function test_student_export_returns_xlsx_download(): void
    {
        $user = $this->operator(['students.export', 'students.view-sensitive']);
        Student::create([
            'full_name' => 'Siswa Uji',
            'nisn' => '0012345678',
            'gender' => 'male',
            'status' => 'active',
            'nik' => '1234567890123456',
            'address' => 'Jalan Contoh 1',
            'phone' => '081234567890',
        ]);

        $response = $this->actingAs($user)->get('/api/v1/mobile/exports/students');

        $response->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', (string) $response->headers->get('content-type'));
        $this->assertStringContainsString('attachment', (string) $response->headers->get('content-disposition'));
    }

    public function test_student_export_masks_sensitive_data_without_sensitive_permission(): void
    {
        $user = $this->operator(['students.export']);
        Student::create([
            'full_name' => 'Siswa Uji',
            'nisn' => '0012345678',
            'gender' => 'male',
            'status' => 'active',
            'nik' => '1234567890123456',
            'address' => 'Jalan Contoh 1',
            'phone' => '081234567890',
        ]);

        $path = app(StudentExportService::class)->export(
            StudentController::filtered(Request::create('/api/v1/mobile/exports/students', 'GET')),
            $user,
        );

        $sheets = (new SimpleXlsxService)->read($path);
        $sheet = reset($sheets);
        $data = array_values($sheet[2]);

        $this->assertStringStartsWith('*', (string) $data[3]);
        $this->assertSame('Data disembunyikan', $data[10]);
        $this->assertStringStartsWith('*', (string) $data[11]);
    }

    public function test_personnel_export_returns_xlsx_download(): void
    {
        $user = $this->operator(['personnel.export', 'personnel.view-sensitive']);
        Personnel::create([
            'full_name' => 'Guru Uji',
            'gender' => 'male',
            'employment_status' => 'Tetap',
            'position' => 'Guru',
            'is_active' => true,
            'nip' => '0012345678',
            'bank_account_number' => '1234567890',
            'phone' => '081234567890',
            'email' => 'guru@example.com',
        ]);

        $response = $this->actingAs($user)->get('/api/v1/mobile/exports/personnel');

        $response->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', (string) $response->headers->get('content-type'));
        $this->assertStringContainsString('attachment', (string) $response->headers->get('content-disposition'));
    }

    public function test_personnel_export_masks_sensitive_data_without_sensitive_permission(): void
    {
        $user = $this->operator(['personnel.export']);
        Personnel::create([
            'full_name' => 'Guru Uji',
            'gender' => 'male',
            'employment_status' => 'Tetap',
            'position' => 'Guru',
            'is_active' => true,
            'nip' => '0012345678',
            'bank_account_number' => '1234567890',
            'phone' => '081234567890',
            'email' => 'guru@example.com',
        ]);

        $path = app(PersonnelExportService::class)->export(
            PersonnelController::filtered(Request::create('/api/v1/mobile/exports/personnel', 'GET')),
            $user,
        );

        $sheets = (new SimpleXlsxService)->read($path);
        $sheet = reset($sheets);
        $data = array_values($sheet[2]);

        $this->assertStringStartsWith('*', (string) $data[6]);
        $this->assertStringStartsWith('*', (string) $data[15]);
        $this->assertStringStartsWith('*', (string) $data[16]);
        $this->assertStringContainsString('@', (string) $data[17]);
    }

    private function operator(array $permissions): User
    {
        $user = User::factory()->create(['is_active' => true, 'must_change_password' => false]);
        foreach ($permissions as $permission) {
            $user->givePermissionTo(Permission::findOrCreate($permission));
        }

        return $user;
    }
}