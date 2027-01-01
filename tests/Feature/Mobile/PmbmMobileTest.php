<?php

declare(strict_types=1);

namespace Tests\Feature\Mobile;

use App\Enums\Pmbm\ApplicantStatus;
use App\Models\AcademicYear;
use App\Models\Pmbm\PmbmApplicant;
use App\Models\PmbmDocumentRequirement;
use App\Models\PmbmPeriod;
use App\Models\Pmbm\PmbmSetting;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class PmbmMobileTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $panitia;
    private User $bendahara;
    private AcademicYear $year;
    private PmbmPeriod $period;
    private PmbmSetting $setting;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);

        $this->admin = $this->userWithPermissions([
            'pmbm.applicant.view', 'pmbm.applicant.view-sensitive', 'pmbm.applicant.update',
            'pmbm.document.view', 'pmbm.document.verify', 'pmbm.fitting.manage',
            'pmbm.interview.manage', 'pmbm.observation.manage', 'pmbm.decision.approve',
            'pmbm.enrollment.convert', 'pmbm.payment.view', 'pmbm.payment.record',
            'pmbm.payment.verify', 'pmbm.setting.view', 'pmbm.settings.update',
            'pmbm.report.view', 'pmbm.report.export',
        ]);
        $this->panitia = $this->userWithPermissions([
            'pmbm.applicant.view', 'pmbm.document.view', 'pmbm.document.verify',
            'pmbm.fitting.manage', 'pmbm.interview.manage', 'pmbm.observation.manage',
            'pmbm.decision.approve', 'pmbm.enrollment.convert', 'pmbm.payment.view',
        ]);
        $this->bendahara = $this->userWithPermissions(['pmbm.payment.view', 'pmbm.payment.record', 'pmbm.payment.verify']);

        $this->year = AcademicYear::create(['name' => '2026/2027', 'starts_at' => '2026-07-01', 'ends_at' => '2027-06-30', 'is_active' => true]);
        $this->period = PmbmPeriod::create(['academic_year_id' => $this->year->id, 'number_prefix' => 'PMBM-MIMNU', 'is_open' => true]);
        $this->setting = PmbmSetting::create([
            'academic_year_id' => $this->year->id,
            'title' => 'Penerimaan Murid Baru 2026/2027',
            'enabled' => true,
            'online_registration_enabled' => true,
            'offline_registration_enabled' => true,
            'registration_open_at' => now()->subDay(),
            'registration_close_at' => now()->addMonth(),
            'minimum_initial_payment_percent' => 50,
            'allowed_payment_methods' => ['bank_transfer', 'virtual_account'],
            'payment_proof_required' => false,
            'require_fitting' => false,
            'require_parent_interview' => false,
            'require_child_interview' => false,
            'require_child_observation' => false,
            'require_headmaster_approval' => true,
            'fee_items' => [['name' => 'Pendaftaran', 'male' => 100000, 'female' => 100000]],
            'schedule_items' => [['title' => 'Gelombang 1', 'description' => 'Sesi online', 'scheduled_at' => now()->addWeek()->toIso8601String()]],
        ]);
        $this->setting->documentRequirements()->create([
            'pmbm_period_id' => $this->period->id,
            'code' => 'akta', 'label' => 'Akta kelahiran', 'is_required' => true, 'is_active' => true, 'channel' => 'both', 'sort_order' => 1,
        ]);
    }

    private function userWithPermissions(array $permissions): User
    {
        $user = User::factory()->create(['email' => Str::random(20).'@example.test', 'password' => bcrypt('password123')]);
        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        $user->givePermissionTo($permissions);

        return $user;
    }

    private function payload(string $nik, string $name = 'Ahmad Fauzi', ?string $nisn = null): array
    {
        return [
            'academic_year_id' => $this->year->id,
            'full_name' => $name,
            'nickname' => 'Ahmad',
            'nik' => $nik,
            'nisn' => $nisn ?? '0060000001',
            'citizenship' => 'wni',
            'gender' => 'male',
            'birth_place' => 'Bandung',
            'birth_date' => '2015-01-01',
            'religion' => 'Islam',
            'aspiration' => 'S1',
            'child_order' => 1,
            'sibling_count' => 0,
            'parent_email' => 'ahmad@example.test',
            'parent_phone' => '08123456789',
            'guardian_type' => 'father',
            'guardian_name' => 'Bapak Ahmad',
            'guardian_phone' => '08123456789',
            'father_status' => 'alive',
            'father_name' => 'Bapak Ahmad',
            'mother_status' => 'alive',
            'mother_name' => 'Ibu Siti',
            'address_street' => 'Jl. Contoh No. 1',
            'rt' => '01',
            'rw' => '01',
            'village' => 'Cimahi',
            'district' => 'Cimahi',
            'city' => 'Bandung',
            'province' => 'Jawa Barat',
            'consent' => '1',
        ];
    }

    private function draftPayload(string $nik, string $name = 'Ahmad Fauzi', ?string $nisn = null): array
    {
        return array_merge($this->payload($nik, $name, $nisn), [
            'nickname' => 'Ahmad',
        ]);
    }

    private static int $nikSequence = 0;
    private static int $nisnSequence = 0;

    private function applicant(): PmbmApplicant
    {
        $nik = sprintf('3201%014d', ++self::$nikSequence);
        $nisn = sprintf('006000000%04d', ++self::$nisnSequence);
        $response = $this->postJson('/api/v1/mobile/pmbm/public/drafts', $this->draftPayload($nik, 'Ahmad Fauzi', $nisn))->assertCreated();
        $token = (string) $response->json('data.token');
        $this->postJson('/api/v1/mobile/pmbm/public/drafts/'.$token.'/submit', $this->payload($nik, 'Ahmad Fauzi', $nisn))->assertCreated();

        return PmbmApplicant::query()->where('public_token', $token)->firstOrFail();
    }

    private function uploadDocument(PmbmApplicant $applicant, string $type = 'akta'): string
    {
        $response = $this->post(
            '/api/v1/mobile/pmbm/public/drafts/'.$applicant->public_token.'/documents',
            ['document_type' => $type, 'document' => UploadedFile::fake()->createWithContent($type.'.pdf', "%PDF-1.4\ntest")],
            ['Accept' => 'application/json'],
        )->assertCreated();

        return (string) $response->json('data.id');
    }

    public function test_public_information_is_read_only_and_has_no_sensitive_data(): void
    {
        $response = $this->getJson('/api/v1/mobile/pmbm/public/information')
            ->assertOk()
            ->assertJsonPath('data.registration.state', 'open')
            ->assertJsonPath('data.academic_year.name', '2026/2027')
            ->assertJsonPath('data.fees.0.name', 'Pendaftaran');

        $response->assertJsonMissingPath('data.nik');
        $response->assertJsonMissingPath('data.parent_phone');
        $this->getJson('/api/v1/mobile/pmbm/public/requirements')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/mobile/pmbm/public/fees')->assertOk()->assertJsonPath('data.0.name', 'Pendaftaran');
        $this->getJson('/api/v1/mobile/pmbm/public/schedules')->assertOk()->assertJsonPath('data.0.title', 'Gelombang 1');
    }

    public function test_draft_saves_and_submit_is_idempotent(): void
    {
        $draft = $this->postJson('/api/v1/mobile/pmbm/public/drafts', $this->draftPayload('3201000000000002'))
            ->assertCreated()
            ->assertJsonPath('data.status.code', 'draft');

        $token = (string) $draft->json('data.token');
        $this->patchJson('/api/v1/mobile/pmbm/public/drafts/'.$token, [
            'full_name' => 'Ahmad Fauzi Updated',
            'parent_phone' => '081200000000',
        ])->assertOk();

        $first = $this->postJson('/api/v1/mobile/pmbm/public/drafts/'.$token.'/submit', $this->payload('3201000000000002', 'Ahmad Fauzi Updated'))->assertCreated();
        $this->assertNotNull($first->json('data.registration_number'));
        $this->postJson('/api/v1/mobile/pmbm/public/drafts/'.$token.'/submit', $this->payload('3201000000000002', 'Ahmad Fauzi Updated'))->assertCreated();

        $applicant = PmbmApplicant::query()->where('public_token', $token)->firstOrFail();
        $this->assertSame('submitted', $applicant->status->value);
        $this->assertSame(1, PmbmApplicant::query()->where('nik', '3201000000000002')->count());
    }

    public function test_public_document_upload_download_and_other_token_is_404(): void
    {
        $applicant = $this->applicant();
        $documentId = $this->uploadDocument($applicant);

        $this->getJson('/api/v1/mobile/pmbm/public/drafts/'.$applicant->public_token.'/documents')
            ->assertOk()
            ->assertJsonPath('data.0.id', (int) $documentId)
            ->assertJsonPath('data.0.code', 'akta');

        $this->get('/api/v1/mobile/pmbm/public/drafts/'.$applicant->public_token.'/documents/'.$documentId.'/download')
            ->assertOk();

        $other = $this->applicant();
        $this->get('/api/v1/mobile/pmbm/public/drafts/'.$other->public_token.'/documents/'.$documentId.'/download')->assertNotFound();
        $this->get('/api/v1/mobile/pmbm/public/drafts/'.$other->public_token.'/documents/'.$documentId.'/download')->assertNotFound();
    }

    public function test_status_uses_token_and_registration_number_requires_birth_date(): void
    {
        $applicant = $this->applicant();
        $this->getJson('/api/v1/mobile/pmbm/public/status/'.$applicant->public_token)
            ->assertOk()
            ->assertJsonPath('data.id', $applicant->id)
            ->assertJsonPath('data.status.code', 'submitted');

        $this->getJson('/api/v1/mobile/pmbm/public/status')
            ->assertNotFound();
        $this->getJson('/api/v1/mobile/pmbm/public/status?registration_number='.$applicant->registration_number.'&birth_date=2015-01-01')
            ->assertOk()
            ->assertJsonPath('data.id', $applicant->id);
        $this->getJson('/api/v1/mobile/pmbm/public/status?registration_number='.$applicant->registration_number.'&birth_date=2015-01-02')
            ->assertNotFound();
    }

    public function test_public_payment_is_idempotent_and_staff_verification_is_replay_safe(): void
    {
        $applicant = $this->applicant();
        $payload = [
            'payment_stage' => 'initial',
            'amount' => 50000,
            'payment_method' => 'bank_transfer',
            'reference_number' => 'REF-SPMB-1',
            'paid_at' => now()->subMinute()->toDateString(),
        ];
        $headers = ['Idempotency-Key' => 'pmbm-pay-1'];

        $first = $this->postJson('/api/v1/mobile/pmbm/public/drafts/'.$applicant->public_token.'/payments', $payload, $headers)->assertCreated();
        $second = $this->postJson('/api/v1/mobile/pmbm/public/drafts/'.$applicant->public_token.'/payments', $payload, $headers)->assertOk()->assertJsonPath('idempotent', true);
        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame(1, $applicant->payments()->count());

        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/mobile/pmbm/applicants/'.$applicant->id.'/payments/'.$first->json('data.id').'/verify', ['approved' => true, 'note' => 'Diterima'])
            ->assertOk();
        $again = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/mobile/pmbm/applicants/'.$applicant->id.'/payments/'.$first->json('data.id').'/verify', ['approved' => true, 'note' => 'Diterima'])
            ->assertOk();

        $this->assertSame(1, $applicant->payments()->count());
        $this->assertSame('verified', $applicant->payments()->first()->status->value);
    }

    public function test_full_decision_flow_reports_and_acceptance_url(): void
    {
        $applicant = $this->applicant();
        $documentId = $this->uploadDocument($applicant);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/mobile/pmbm/applicants/'.$applicant->id.'/documents/'.$documentId.'/verify', ['status' => 'valid', 'note' => 'Lengkap'])
            ->assertOk();
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/mobile/pmbm/applicants/'.$applicant->id.'/verify', ['note' => 'Selesai'])
            ->assertOk();

        $payment = $this->postJson('/api/v1/mobile/pmbm/public/drafts/'.$applicant->public_token.'/payments', [
            'payment_stage' => 'initial',
            'amount' => 50000,
            'payment_method' => 'bank_transfer',
            'reference_number' => 'REF-SPMB-2',
            'paid_at' => now()->subMinute()->toDateString(),
        ])->assertCreated();

        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/mobile/pmbm/applicants/'.$applicant->id.'/payments/'.$payment->json('data.id').'/verify', ['approved' => true])
            ->assertOk();

        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/mobile/pmbm/applicants/'.$applicant->id.'/decision', ['decision' => 'accepted', 'public_note' => 'Diterima', 'internal_note' => 'Lolos'])
            ->assertOk();
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/mobile/pmbm/applicants/'.$applicant->id.'/decision/approve')
            ->assertOk();
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/mobile/pmbm/applicants/'.$applicant->id.'/decision/publish')
            ->assertOk();

        $applicant->refresh();
        $this->assertSame('accepted', $applicant->status->value);
        $this->assertNotNull($applicant->decision->published_at);
        $this->assertNotNull($applicant->decision->acceptance_letter_number);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/mobile/pmbm/applicants')
            ->assertOk()
            ->assertJsonPath('data.0.status.code', 'accepted');
        $history = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/mobile/pmbm/applicants/'.$applicant->id.'/history')
            ->assertOk();
        $this->assertIsArray($history->json('data'));
        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/mobile/pmbm/reports/summary')
            ->assertOk()
            ->assertJsonPath('data.total', 1);
        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/mobile/pmbm/reports/export')
            ->assertOk();

        $this->get('/api/v1/mobile/pmbm/public/drafts/'.$applicant->public_token.'/acceptance')
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_admin_cannot_access_other_applicant_document_without_permission_or_owner(): void
    {
        $applicant = $this->applicant();
        $documentId = $this->uploadDocument($applicant);

        $this->actingAs($this->panitia, 'sanctum')
            ->getJson('/api/v1/mobile/pmbm/applicants/'.$applicant->id.'/documents/'.$documentId.'/download')
            ->assertOk();
        $this->actingAs($this->panitia, 'sanctum')
            ->postJson('/api/v1/mobile/pmbm/applicants/'.$applicant->id.'/documents/'.$documentId.'/verify', ['status' => 'valid'])
            ->assertOk();
        $this->actingAs($this->bendahara, 'sanctum')
            ->postJson('/api/v1/mobile/pmbm/applicants/'.$applicant->id.'/verify', ['note' => 'Selesai'])
            ->assertForbidden();
        $this->actingAs($this->bendahara, 'sanctum')
            ->postJson('/api/v1/mobile/pmbm/applicants/'.$applicant->id.'/documents/'.$documentId.'/verify', ['status' => 'valid'])
            ->assertForbidden();
    }

    public function test_public_token_cannot_access_another_applicant_document(): void
    {
        $applicant = $this->applicant();
        $documentId = $this->uploadDocument($applicant);
        $other = $this->applicant();

        $this->get('/api/v1/mobile/pmbm/public/drafts/'.$other->public_token.'/documents/'.$documentId.'/download')->assertNotFound();
    }

    public function test_unauthenticated_and_forbidden_admin_access(): void
    {
        $applicant = $this->applicant();
        $this->getJson('/api/v1/mobile/pmbm/applicants')->assertUnauthorized();
        $this->postJson('/api/v1/mobile/pmbm/applicants/'.$applicant->id.'/decision', ['decision' => 'accepted'])->assertUnauthorized();

        $this->actingAs($this->bendahara, 'sanctum')
            ->postJson('/api/v1/mobile/pmbm/applicants/'.$applicant->id.'/fitting/schedule', ['scheduled_at' => now()->addDay()->toIso8601String()])
            ->assertForbidden();
    }

    public function test_settings_are_managed_only_with_permission_and_public_fees_update(): void
    {
        $response = $this->actingAs($this->admin, 'sanctum')
            ->putJson('/api/v1/mobile/pmbm/settings/'.$this->period->id, [
                'quota' => 120,
                'allowed_payment_methods' => ['virtual_account'],
                'fee_items' => [['name' => 'Pendaftaran', 'amount' => 120000]],
            ])
            ->assertOk();

        $response->assertJsonPath('data.fees.0.amount', 120000);
        $this->assertDatabaseHas('pmbm_settings', ['id' => $this->setting->id, 'quota_total' => 120]);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/mobile/pmbm/settings/'.$this->period->id.'/documents', [
                'code' => 'kk_baru', 'label' => 'KK baru', 'is_required' => true, 'channel' => 'both',
            ])
            ->assertCreated();
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/mobile/pmbm/settings/'.$this->period->id.'/questions', [
                'audience' => 'parent', 'question' => 'Kebutuhan khusus?', 'options' => ['tidak', 'ada'], 'required' => true,
            ])
            ->assertCreated();
        $this->actingAs($this->admin, 'sanctum')
            ->putJson('/api/v1/mobile/pmbm/settings/'.$this->period->id.'/schedule', ['schedule_items' => [['title' => 'Gelombang 2', 'description' => 'Sesi luring']]])
            ->assertOk();

        $this->getJson('/api/v1/mobile/pmbm/public/fees')->assertOk()->assertJsonPath('data.0.name', 'Pendaftaran');
        $this->actingAs($this->panitia, 'sanctum')
            ->postJson('/api/v1/mobile/pmbm/settings/'.$this->period->id.'/questions', [
                'audience' => 'parent', 'question' => 'Tanpa izin',
            ])
            ->assertForbidden();
    }

    public function test_invalid_document_and_payment_validation(): void
    {
        $applicant = $this->applicant();
        $this->post(
            '/api/v1/mobile/pmbm/public/drafts/'.$applicant->public_token.'/documents',
            ['document_type' => 'akta', 'document' => UploadedFile::fake()->create('script.php', 1, 'application/x-php')],
            ['Accept' => 'application/json'],
        )->assertUnprocessable();

        $this->postJson('/api/v1/mobile/pmbm/public/drafts/'.$applicant->public_token.'/payments', [
            'payment_stage' => 'initial',
            'amount' => 999999999,
            'payment_method' => 'bank_transfer',
            'paid_at' => now()->toDateString(),
        ])->assertUnprocessable();
    }
}