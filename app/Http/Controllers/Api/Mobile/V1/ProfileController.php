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

        $guardian = $user->guardianProfile;

        return response()->json($this->ok([
            'user' => new \App\Http\Resources\Mobile\UserResource($user),
            'guardian' => $guardian === null ? null : [
                'id' => $guardian->id,
                'name' => $guardian->name,
                'phone_number' => $guardian->phone_number,
                'relationship' => $guardian->relationship,
                'is_active' => (bool) $guardian->is_active,
                'children_count' => $guardian->students()->count(),
            ],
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

        $guardian = $user->guardianProfile;
        if ($guardian !== null) {
            $guardian->forceFill([
                'name' => $validated['name'],
                'phone_number' => $validated['phone'] ?? $guardian->phone_number,
            ])->save();
        }

        $user->load('roles', 'personnel', 'guardianProfile');
        $guardian = $user->guardianProfile;

        return response()->json($this->ok([
            'user' => new \App\Http\Resources\Mobile\UserResource($user),
            'guardian' => $guardian === null ? null : [
                'id' => $guardian->id,
                'name' => $guardian->name,
                'phone_number' => $guardian->phone_number,
                'relationship' => $guardian->relationship,
                'is_active' => (bool) $guardian->is_active,
                'children_count' => $guardian->students()->count(),
            ],
        ], 'Profil berhasil diperbarui.'));
    }
}