<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1\Hrd;

use App\Http\Controllers\Api\Mobile\V1\Concerns\Paginates;
use App\Http\Resources\Mobile\PersonnelResource;
use App\Models\Personnel;
use App\Services\Personnel\ResolvePersonnelAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PersonnelController
{
    use Paginates;

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()?->can('personnel.view') === true, 403, 'Anda tidak memiliki izin melihat personalia.');

        $query = Personnel::query()->withExists('user as has_account');
        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $query->where(function ($builder) use ($search): void {
                $builder->where('full_name', 'like', "%{$search}%")
                    ->orWhere('position', 'like', "%{$search}%")
                    ->orWhere('foundation_employee_number', 'like', "%{$search}%")
                    ->orWhere('nip', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }
        foreach (['gender', 'employment_status', 'position', 'certification_status'] as $field) {
            if ($request->filled($field)) {
                $query->where($field, $request->query($field));
            }
        }
        if ($request->filled('active')) {
            $query->where('is_active', $request->boolean('active'));
        }
        if ($request->query('account') === 'connected') {
            $query->whereHas('user');
        } elseif ($request->query('account') === 'none') {
            $query->whereDoesntHave('user');
        }

        $sort = (string) $request->query('sort', 'full_name');
        if (! in_array($sort, ['full_name', 'position', 'employment_status', 'created_at'], true)) {
            $sort = 'full_name';
        }
        $direction = $request->query('direction') === 'desc' ? 'desc' : 'asc';

        return response()->json($this->paginated($query->orderBy($sort, $direction), $request, PersonnelResource::class));
    }

    public function me(Request $request): JsonResponse
    {
        $personnel = app(ResolvePersonnelAccount::class)->handle($request->user());
        abort_if($personnel === null, 403, 'Akun belum terhubung dengan data personalia aktif.');

        return response()->json(['data' => new PersonnelResource($personnel), 'message' => 'Profil personalia dimuat.']);
    }

    public function show(Request $request, Personnel $personnel): JsonResponse
    {
        if ($request->user()?->can('personnel.view') !== true) {
            $self = app(ResolvePersonnelAccount::class)->handle($request->user());
            abort_if($self === null || $self->id !== $personnel->id, 403, 'Anda tidak memiliki izin melihat personalia ini.');
        }

        return response()->json(['data' => new PersonnelResource($personnel), 'message' => 'Data personalia dimuat.']);
    }
}
