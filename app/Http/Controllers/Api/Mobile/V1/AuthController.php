<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    use Concerns\ApiResponse;

    public function login(LoginRequest $request): JsonResponse
    {
        $login = strtolower(trim((string) $request->input('login')));
        $password = (string) $request->input('password');

        $user = User::query()
            ->where(fn ($query) => $query->where('email', $login)->orWhere('username', $login))
            ->first();

        if ($user === null || ! Hash::check($password, $user->password)) {
            return response()->json(
                $this->error('Login atau password salah.', 422, ['login' => ['Login atau password salah.']], 'INVALID_CREDENTIALS'),
                422
            );
        }

        if (! $user->is_active) {
            return response()->json(
                $this->error('Akun Anda sedang dinonaktifkan. Hubungi tuan rumah madrasah.', 403, [], 'ACCOUNT_INACTIVE'),
                403
            );
        }

        $device = substr((string) $request->input('device_name', 'flutter-android'), 0, 100);

        $user->forceFill(['last_login_at' => now()])->save();

        $token = $user->createToken('mobile-'.$device, ['*'], now()->addDays(7));

        return response()->json($this->ok([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
            'user' => new \App\Http\Resources\Mobile\UserResource($user->load('roles', 'personnel', 'guardianProfile')),
            'permissions' => $user->getAllPermissions()->pluck('name')->values(),
            'menu' => app(\App\Services\Mobile\MenuService::class)->menu($user),
            'must_change_password' => (bool) $user->must_change_password,
        ], 'Login berhasil.'), 200);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load('roles', 'personnel', 'guardianProfile');

        return response()->json($this->ok([
            'user' => new \App\Http\Resources\Mobile\UserResource($user),
            'permissions' => $user->getAllPermissions()->pluck('name')->values(),
        ], 'Profil sesi berhasil diambil.'));
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json($this->ok(null, 'Sesi telah berakhir.'), 200);
    }

    public function logoutAll(Request $request): JsonResponse
    {
        $request->user()->tokens()->delete();

        return response()->json($this->ok(null, 'Semua sesi telah berakhir.'), 200);
    }

    public function refresh(Request $request): JsonResponse
    {
        $current = $request->user()->currentAccessToken();
        $current?->delete();

        $device = substr((string) $request->input('device_name', 'flutter-android'), 0, 100);
        $token = $request->user()->createToken('mobile-'.$device, ['*'], now()->addDays(7));

        return response()->json($this->ok([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
        ], 'Token baru telah diissues.'));
    }

    public function updatePassword(Request $request): JsonResponse
    {
        $rules = [
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ];

        $validated = $request->validate($rules);

        $user = $request->user();

        if (! Hash::check($validated['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['Password lama tidak cocok.'],
            ]);
        }

        $user->forceFill([
            'password' => $validated['password'],
            'must_change_password' => false,
        ])->save();

        $user->tokens()->where('id', '!=', $user->currentAccessToken()->id)->delete();

        return response()->json($this->ok(null, 'Password berhasil diubah.'), 200);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'email']]);

        $status = Password::sendResetLink($request->only('email'));

        return response()->json($this->ok([
            'status' => $status === Password::RESET_LINK_SENT ? 'reset_link_sent' : 'reset_link_not_sent',
        ], $status === Password::RESET_LINK_SENT
            ? 'Tautan pengaturan ulang password telah dikirim ke email terdaftar.'
            : 'Jika email terdaftar, tautan pengaturan ulang password telah dikirim.'));
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $status = Password::reset(
            $validated,
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => $password,
                    'must_change_password' => false,
                ])->save();
                $user->tokens()->delete();
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => ['Tautan atau password tidak valid.'],
            ]);
        }

        return response()->json($this->ok(null, 'Password berhasil diubah.'), 200);
    }
}