<?php

namespace Tests\Feature\Mobile;

use App\Mail\ManualServiceEmail;
use App\Models\{OutgoingEmail, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class EmailMobileTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_access_email_history(): void
    {
        $this->getJson('/api/v1/mobile/email/outgoing')->assertUnauthorized();
    }

    public function test_user_without_permission_cannot_send_or_read_email(): void
    {
        $member = User::factory()->create(['is_active' => true, 'must_change_password' => false]);

        $this->actingAs($member)
            ->postJson('/api/v1/mobile/email/outgoing', [
                'to_addresses' => ['laravel@example.com'],
                'subject' => 'Ada',
                'body' => 'Isi',
                'action' => 'send',
            ])
            ->assertForbidden();

        $this->actingAs($member)
            ->getJson('/api/v1/mobile/email/outgoing')
            ->assertForbidden();
    }

    public function test_draft_can_be_saved_and_sent(): void
    {
        Mail::fake();
        $user = $this->operator(['email-service.send', 'email-service.view']);

        $this->actingAs($user)->postJson('/api/v1/mobile/email/outgoing', [
            'to_addresses' => ['kelas-9@example.com'],
            'subject' => 'Jadwal Kuis',
            'body' => 'Kuis berikutnya hari Senin.',
            'action' => 'draft',
        ])->assertCreated()->assertJsonPath('data.email.status', 'draft');

        $emailId = (int) $this->getJson('/api/v1/mobile/email/outgoing')
            ->assertOk()
            ->json('data.0.id');

        $this->actingAs($user)
            ->postJson("/api/v1/mobile/email/outgoing/{$emailId}/send")
            ->assertOk()
            ->assertJsonPath('data.email.status', 'sent');

        Mail::assertSentTimes(ManualServiceEmail::class, 1);
    }

    public function test_send_is_idempotent_with_the_same_key(): void
    {
        Mail::fake();
        $user = $this->operator(['email-service.send', 'email-service.view']);

        $payload = [
            'to_addresses' => ['kelas-9@example.com', 'kelas-10@example.com'],
            'subject' => 'Pengingat Ujian',
            'body' => 'Silakan hadir tepat waktu.',
            'action' => 'send',
            'idempotency_key' => 'email-ujian-001',
        ];

        $first = $this->actingAs($user)->postJson('/api/v1/mobile/email/outgoing', $payload)
            ->assertCreated()
            ->assertJsonPath('data.replayed', false);

        $second = $this->actingAs($user)->postJson('/api/v1/mobile/email/outgoing', $payload)
            ->assertOk()
            ->assertJsonPath('data.replayed', true)
            ->assertJsonPath('data.email.id', $first->json('data.email.id'));

        Mail::assertSentTimes(ManualServiceEmail::class, 1);
    }

    public function test_same_idempotency_key_with_different_payload_is_rejected(): void
    {
        Mail::fake();
        $user = $this->operator(['email-service.send', 'email-service.view']);

        $this->actingAs($user)->postJson('/api/v1/mobile/email/outgoing', [
            'to_addresses' => ['kelas-9@example.com'],
            'subject' => 'Dengan Kunci',
            'body' => 'Isi pertama.',
            'action' => 'send',
            'idempotency_key' => 'key-konflik',
        ])->assertCreated();

        $this->actingAs($user)->postJson('/api/v1/mobile/email/outgoing', [
            'to_addresses' => ['kelas-9@example.com'],
            'subject' => 'Kunci Yang Lain',
            'body' => 'Isi kedua.',
            'action' => 'send',
            'idempotency_key' => 'key-konflik',
        ])->assertJsonValidationErrors(['idempotency_key']);

        Mail::assertSentTimes(ManualServiceEmail::class, 1);
    }

    public function test_duplicate_recipients_within_one_batch_are_rejected(): void
    {
        Mail::fake();
        $user = $this->operator(['email-service.send', 'email-service.view']);

        $this->actingAs($user)->postJson('/api/v1/mobile/email/outgoing', [
            'to_addresses' => ['sama@example.com'],
            'cc_addresses' => ['sama@example.com'],
            'subject' => 'Duplikat',
            'body' => 'Isi',
            'action' => 'send',
            'idempotency_key' => 'key-duplikat',
        ])->assertJsonValidationErrors(['to_addresses']);

        Mail::assertNothingSent();
    }

    public function test_mass_recipients_send_one_email_without_duplicates(): void
    {
        Mail::fake();
        $user = $this->operator(['email-service.send', 'email-service.view']);

        $this->actingAs($user)->postJson('/api/v1/mobile/email/outgoing', [
            'to_addresses' => ['a@example.com', 'b@example.com', 'c@example.com'],
            'subject' => 'Massal',
            'body' => 'Isi massal.',
            'action' => 'send',
            'idempotency_key' => 'key-massal',
        ])->assertCreated();

        Mail::assertSentTimes(ManualServiceEmail::class, 1);
        $this->assertDatabaseHas('outgoing_emails', [
            'subject' => 'Massal',
            'idempotency_key' => 'key-massal',
        ]);
    }

    public function test_attachment_download_is_private_and_owner_only(): void
    {
        Mail::fake();
        Storage::fake('local');
        $user = $this->operator(['email-service.send', 'email-service.view']);
        $other = User::factory()->create(['is_active' => true, 'must_change_password' => false]);
        $other->givePermissionTo(Permission::findOrCreate('email-service.view'));

        $this->actingAs($user)->post('/api/v1/mobile/email/outgoing', [
            'to_addresses' => ['kelas-9@example.com'],
            'subject' => 'Surat dengan Lampiran',
            'body' => 'Lampiran surat.',
            'action' => 'send',
            'attachments' => [UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf')],
            'idempotency_key' => 'key-lampiran',
        ], ['Accept' => 'application/json'])->assertCreated();

        $emailId = (int) OutgoingEmail::firstOrFail()->id;

        $response = $this->actingAs($user)
            ->get("/api/v1/mobile/email/outgoing/{$emailId}/attachments/0/download");
        $response->assertOk();
        $this->assertStringContainsString('attachment', (string) $response->headers->get('content-disposition'));

        $this->actingAs($other)
            ->get("/api/v1/mobile/email/outgoing/{$emailId}/attachments/0/download")
            ->assertNotFound();

        $this->actingAs($user)
            ->getJson('/api/v1/mobile/email/outgoing/'.$emailId)
            ->assertOk()
            ->assertJsonMissingPath('data.email.attachments.0.path');
    }

    public function test_history_is_scoped_to_the_authenticated_user_and_shows_status(): void
    {
        Mail::fake();
        $user = $this->operator(['email-service.send', 'email-service.view']);
        $other = User::factory()->create(['is_active' => true, 'must_change_password' => false]);
        $other->givePermissionTo(Permission::findOrCreate('email-service.send'));
        $other->givePermissionTo(Permission::findOrCreate('email-service.view'));

        $this->actingAs($user)->postJson('/api/v1/mobile/email/outgoing', [
            'to_addresses' => ['kelas-9@example.com'],
            'subject' => 'Email Saya',
            'body' => 'Isi',
            'action' => 'draft',
            'idempotency_key' => 'key-saya',
        ])->assertCreated();

        $this->actingAs($other)->postJson('/api/v1/mobile/email/outgoing', [
            'to_addresses' => ['kelas-9@example.com'],
            'subject' => 'Email Orang Lain',
            'body' => 'Isi',
            'action' => 'draft',
            'idempotency_key' => 'key-lain',
        ])->assertCreated();

        $this->actingAs($user)
            ->getJson('/api/v1/mobile/email/outgoing')
            ->assertOk()
            ->assertJsonFragment(['subject' => 'Email Saya'])
            ->assertJsonMissing(['subject' => 'Email Orang Lain']);

        $this->actingAs($other)
            ->getJson('/api/v1/mobile/email/outgoing')
            ->assertOk()
            ->assertJsonFragment(['subject' => 'Email Orang Lain'])
            ->assertJsonMissing(['subject' => 'Email Saya']);
    }

    public function test_resend_only_works_for_failed_email(): void
    {
        Mail::fake();
        $user = $this->operator(['email-service.send', 'email-service.view']);

        $this->actingAs($user)->postJson('/api/v1/mobile/email/outgoing', [
            'to_addresses' => ['kelas-9@example.com'],
            'subject' => 'Gagal',
            'body' => 'Isi',
            'action' => 'send',
            'idempotency_key' => 'key-gagal',
        ])->assertCreated();

        $emailId = (int) OutgoingEmail::firstOrFail()->id;
        OutgoingEmail::whereKey($emailId)->update(['status' => 'failed']);

        $this->actingAs($user)
            ->postJson("/api/v1/mobile/email/outgoing/{$emailId}/resend")
            ->assertOk();

        Mail::assertSentTimes(ManualServiceEmail::class, 2);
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