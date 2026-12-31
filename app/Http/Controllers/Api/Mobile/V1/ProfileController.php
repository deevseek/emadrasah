<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Api\Mobile\V1\Concerns\ApiResponse;
use App\Models\AcademicYear;
use App\Models\SchoolProfile;
use App\Models\Semester;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    use ApiResponse;

    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user()->load('roles', 'personnel', 'guardianProfile');

        return response()->json($this->ok([
            'user' => new \App\Http\Resources\Mobile\UserResource($user),
            'permissions' => $user->getAllPermissions()->pluck('name')->values(),
        ], 'Profil pengguna berhasil diambil.'));
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
        ]);

        $user = $request->user();
        $user->forceFill(['name' => $validated['name']])->save();

        if ($user->personnel !== null) {
            $personnel = $user->personnel;
            $personnel->forceFill([
                'phone' => $validated['phone'] ?? $personnel->phone,
                'email' => $validated['email'] ?? $personnel->email,
            ])->save();
        }

        return response()->json($this->ok([
            'user' => new \App\Http\Resources\Mobile\UserResource($user->load('roles', 'personnel', 'guardianProfile')),
        ], 'Profil berhasil diperbarui.'));
    }
}