<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasPermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $permissions = explode('|', $permission);

        abort_unless(collect($permissions)->contains(fn (string $item): bool => $request->user()?->can($item) === true), 403);

        return $next($request);
    }
}
