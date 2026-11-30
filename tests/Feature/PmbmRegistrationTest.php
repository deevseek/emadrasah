<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\PmbmApplicant;
use App\Models\PmbmPeriod;
use App\Models\Student;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class PmbmRegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);
        $year = AcademicYear::query()->create(['name' => '2026/2027', 'starts_at' => '2026-07-01', 'ends_at' => '2027-06-30', 'is_active' => true]);
        PmbmPeriod::query()->create(['academic_year_id' => $year->id, 'number_prefix' => 'PMBM-MIMNU', 'is_open' => true]);
    }

    private function payload(string $nik): array
    {
        return [
            'full_name' => 'Ahmad Fauzi', 'nik' => $nik, 'gender' => 'male',
            'birth_date' => '2020-08-15', 'guardian_name' => 'Siti Aminah',
            'guardian_phone' => '081234567890', 'address' => 'Demak', 'consent' => '1',
        ];
    }

    public function test_online_registration_uses_unique_numbers_without_creating_students(): void
    {
        $this->post(route('pmbm.store'), $this->payload('1234567890123456'))->assertRedirect();
        $this->post(route('pmbm.store'), $this->payload('1234567890123457'))->assertRedirect();
        $this->assertSame(2, PmbmApplicant::query()->count());
        $this->assertSame(0, Student::query()->count());
        $this->assertDatabaseHas('pmbm_applicants', ['registration_number' => 'PMBM-MIMNU-2026-0001', 'registration_source' => 'online']);
        $this->assertDatabaseHas('pmbm_applicants', ['registration_number' => 'PMBM-MIMNU-2026-0002']);
        $this->assertSame(4, \DB::table('pmbm_status_histories')->count());
    }

    public function test_duplicate_nik_is_rejected_within_period(): void
    {
        $this->post(route('pmbm.store'), $this->payload('1234567890123456'))->assertRedirect();
        $this->post(route('pmbm.store'), $this->payload('1234567890123456'))->assertSessionHasErrors('nik');
        $this->assertSame(1, PmbmApplicant::query()->count());
    }

    public function test_invalid_document_upload_is_rejected(): void
    {
        $this->post(route('pmbm.store'), [...$this->payload('1234567890123456'), 'documents' => [1 => UploadedFile::fake()->create('script.php', 1, 'application/x-php')]])->assertSessionHasErrors('documents.1');
        $this->assertSame(0, PmbmApplicant::query()->count());
    }

    public function test_guest_cannot_open_offline_registration(): void
    {
        $this->get(route('pmbm.admin.create'))->assertRedirect(route('login'));
    }

    public function test_status_requires_secret_token(): void
    {
        $this->post(route('pmbm.store'), $this->payload('1234567890123456'))->assertRedirect();
        $applicant = PmbmApplicant::query()->firstOrFail();
        $this->get(route('pmbm.status', ['number' => $applicant->registration_number, 'token' => str_repeat('x', 48)]))
            ->assertOk()->assertSee('Data pendaftaran tidak ditemukan.');
    }

    public function test_draft_gets_number_only_after_submission(): void
    {
        $this->post(route('pmbm.draft.save'), ['full_name' => 'Ahmad Fauzi'])->assertOk();
        $draft = PmbmApplicant::query()->firstOrFail();
        $this->assertNull($draft->registration_number);
        $this->assertSame('draft', $draft->status->value);
        $this->post(route('pmbm.store'), $this->payload('1234567890123456'))->assertRedirect();
        $this->assertSame(1, PmbmApplicant::query()->count());
        $this->assertSame('PMBM-MIMNU-2026-0001', $draft->refresh()->registration_number);
    }

    public function test_receipt_pdf_requires_valid_token(): void
    {
        $this->post(route('pmbm.store'), $this->payload('1234567890123456'))->assertRedirect();
        $applicant = PmbmApplicant::query()->firstOrFail();
        $this->get(route('pmbm.receipt.pdf', ['applicant' => $applicant, 'token' => str_repeat('x', 48)]))->assertNotFound();
    }
}
