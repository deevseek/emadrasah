<?php

declare(strict_types=1);

namespace Tests\Feature\Mobile;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthFoundationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $role = \Spatie\Permission\Models\Role::findOrCreate('guru', 'web');
        foreach (['dashboard.view', 'students.view', 'classrooms.view-own'] as $permission) {
            \Spatie\Permission\Models\Permission::findOrCreate($permission, 'web');
        }
        $role->syncPermissions(['dashboard.view', 'students.view', 'classrooms.view-own']);
    }

    public function test_login_returns_token_user_permissions_and_menu(): void
    {
        $user = User::factory()->create([
            'email' => 'guru@example.test',
            'password' => bcrypt('password123'),
        ]);
        $user->assignRole('guru');

        $response = $this->postJson('/api/v1/mobile/auth/login', [
            'login' => 'guru@example.test',
            'password' => 'password123',
            'device_name' => 'flutter-android',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.email', 'guru@example.test')
            ->assertJsonPath('data.must_change_password', false)
            ->assertJsonStructure(['data' => ['token', 'user' => ['id', 'roles'], 'permissions', 'menu' => ['modules', 'navigation']]]);

        $this->assertNotEmpty($response->json('data.token'));
        $this->assertNotEmpty($response->json('data.menu.navigation'));
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/v1/mobile/me')->assertUnauthorized();
    }

    public function test_inactive_user_cannot_log_in(): void
    {
        $user = User::factory()->create([
            'email' => 'inactive@example.test',
            'password' => bcrypt('password123'),
            'is_active' => false,
        ]);

        $this->postJson('/api/v1/mobile/auth/login', [
            'login' => 'inactive@example.test',
            'password' => 'password123',
        ])->assertStatus(403)->assertJsonPath('code', 'ACCOUNT_INACTIVE');
    }

    public function test_invalid_credentials_return_validation_error(): void
    {
        $this->postJson('/api/v1/mobile/auth/login', [
            'login' => 'guru@example.test',
            'password' => 'wrong-password',
        ])->assertStatus(422)->assertJsonPath('code', 'INVALID_CREDENTIALS');
    }

    public function test_token_refresh_and_logout_revoke_token(): void
    {
        $user = User::factory()->create(['password' => bcrypt('password123')]);
        $oldTokenResult = $user->createToken('test');
        $token = $oldTokenResult->plainTextToken;
        $oldTokenId = $oldTokenResult->accessToken->id;

        $response = $this->withToken($token)
            ->postJson('/api/v1/mobile/auth/refresh')
            ->assertOk()
            ->assertJsonStructure(['data' => ['token', 'token_type']]);

        $newToken = $response->json('data.token');
        $this->assertSame(1, $user->tokens()->count());
        $this->assertNull($user->tokens()->find($oldTokenId));

        $this->withToken($newToken)
            ->getJson('/api/v1/mobile/me')
            ->assertOk();

    }

    public function test_logout_all_revokes_every_token(): void
    {
        $user = User::factory()->create(['password' => bcrypt('password123')]);
        $token = $user->createToken('old')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/mobile/auth/logout-all')
            ->assertOk();

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_user_can_change_password_and_other_tokens_are_revoked(): void
    {
        $user = User::factory()->create(['password' => bcrypt('old-password')]);
        $currentToken = $user->createToken('current');
        $otherToken = $user->createToken('other');
        $currentPlain = $currentToken->plainTextToken;
        $currentId = $user->tokens()->where('name', 'current')->first()->id;
        $otherId = $user->tokens()->where('name', 'other')->first()->id;

        $this->withToken($currentPlain)
            ->putJson('/api/v1/mobile/auth/password', [
                'current_password' => 'old-password',
                'password' => 'new-password-123',
                'password_confirmation' => 'new-password-123',
            ])
            ->assertOk();

        $this->assertTrue(\Hash::check('new-password-123', $user->fresh()->password));
        $this->assertFalse($user->fresh()->must_change_password);
        $this->assertNotNull($user->tokens()->find($currentId));
        $this->assertNull($user->tokens()->find($otherId));
        $this->assertSame(1, $user->tokens()->count());
    }

    public function test_revoked_token_is_rejected(): void
    {
        $user = User::factory()->create(['password' => bcrypt('password123')]);
        $token = $user->createToken('old')->plainTextToken;
        $user->tokens()->delete();

        $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->getJson('/api/v1/mobile/me')
            ->assertUnauthorized();
    }
}