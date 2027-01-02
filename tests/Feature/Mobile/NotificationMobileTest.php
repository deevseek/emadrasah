<?php

namespace Tests\Feature\Mobile;

use App\Models\User;
use App\Notifications\ModuleActivityNotification;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationMobileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AccessControlSeeder::class);
    }

    public function test_guest_cannot_access_notifications(): void
    {
        $this->getJson('/api/v1/mobile/notifications')->assertUnauthorized();
    }

    public function test_list_latest_mark_read_and_read_all_are_scoped_to_the_user(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $user->notify(new ModuleActivityNotification(['module_label' => 'Akademik', 'message' => 'Nilai diperbarui.']));
        $user->notify(new ModuleActivityNotification(['module_label' => 'HRD', 'message' => 'Absensi diperbarui.']));
        $other->notify(new ModuleActivityNotification(['module_label' => 'Kesiswaan', 'message' => 'Laporan siswa.']));

        $this->actingAs($user)
            ->getJson('/api/v1/mobile/notifications')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 2)
            ->assertJsonCount(2, 'data.notifications');

        $this->actingAs($user)
            ->getJson('/api/v1/mobile/notifications/latest')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 2)
            ->assertJsonCount(2, 'data.notifications');

        $notification = $user->notifications()->latest('created_at')->firstOrFail();

        $this->actingAs($user)
            ->patchJson('/api/v1/mobile/notifications/'.$notification->id)
            ->assertOk()
            ->assertJsonPath('data.unread_count', 1);

        $this->actingAs($user)
            ->patchJson('/api/v1/mobile/notifications/'.$notification->id)
            ->assertOk()
            ->assertJsonPath('data.unread_count', 1);

        $this->actingAs($user)
            ->patchJson('/api/v1/mobile/notifications/read-all')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 0);

        $this->assertSame(0, $user->unreadNotifications()->count());
        $this->assertSame(1, $other->unreadNotifications()->count());
    }

    public function test_notification_from_existing_activity_workflow_is_visible_to_mobile(): void
    {
        $actor = User::factory()->create();
        $recipient = User::factory()->create();
        $recipient->givePermissionTo('students.view');

        activity('students')->causedBy($actor)->log('Menambahkan siswa baru.');

        $this->assertSame(1, $recipient->notifications()->count());

        $this->actingAs($recipient)
            ->getJson('/api/v1/mobile/notifications')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 1)
            ->assertJsonFragment(['message' => 'Menambahkan siswa baru.']);

        $this->actingAs($recipient)
            ->patchJson('/api/v1/mobile/notifications/read-all')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 0);
    }

    public function test_other_users_notification_is_not_visible_or_readable(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $other->notify(new ModuleActivityNotification(['module_label' => 'Akademik', 'message' => 'Milik lain.']));

        $this->actingAs($user)
            ->getJson('/api/v1/mobile/notifications')
            ->assertOk()
            ->assertJsonCount(0, 'data.notifications');

        $this->actingAs($user)
            ->patchJson('/api/v1/mobile/notifications/'.$other->notifications()->firstOrFail()->id)
            ->assertNotFound();
    }
}