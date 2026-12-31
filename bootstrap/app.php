<?php

use App\Exceptions\AttendanceSecurityException;
use App\Exceptions\RfidUidConflictException;
use App\Http\Middleware\AuthenticateIncomingEmail;
use App\Http\Middleware\AuthenticateRfidDevice;
use App\Http\Middleware\EnsureApplicationIsAvailable;
use App\Http\Middleware\EnsureMobileActive;
use App\Http\Middleware\EnsureUserHasPermission;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\ForcePasswordChange;
use App\Http\Middleware\LogRfidAttendanceRequest;
use App\Http\Middleware\VerifyBriSnapBiCallback;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prependToPriorityList(
            \Illuminate\Routing\Middleware\ThrottleRequests::class,
            AuthenticateRfidDevice::class,
        );
        $trustedProxies = array_values(array_filter(array_map(
            static fn (string $proxy): string => trim($proxy),
            explode(',', (string) env('TRUSTED_PROXIES', '')),
        )));
        if ($trustedProxies !== []) {
            $middleware->trustProxies(
                at: $trustedProxies,
                headers: Request::HEADER_X_FORWARDED_FOR
                    | Request::HEADER_X_FORWARDED_HOST
                    | Request::HEADER_X_FORWARDED_PORT
                    | Request::HEADER_X_FORWARDED_PROTO
                    | Request::HEADER_X_FORWARDED_PREFIX,
            );
        }
        $middleware->appendToGroup('web', EnsureApplicationIsAvailable::class);
        $middleware->alias([
            'active' => EnsureUserIsActive::class,
            'permission' => EnsureUserHasPermission::class,
            'force-password-change' => ForcePasswordChange::class,
            'mobile.active' => EnsureMobileActive::class,
            'rfid.device' => AuthenticateRfidDevice::class,
            'rfid.attendance.diagnostics' => LogRfidAttendanceRequest::class,
            'bri.callback' => VerifyBriSnapBiCallback::class,
            'email.incoming' => AuthenticateIncomingEmail::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (AttendanceSecurityException $exception, Request $request) {
            if ($request->expectsJson()) return response()->json(['error'=>['code'=>$exception->errorCode,'message'=>$exception->getMessage()]],$exception->status);
            return back()->withErrors(['attendance'=>$exception->getMessage()]);
        });
        $exceptions->render(function (RfidUidConflictException $exception, Request $request) {
            if (! $request->expectsJson()) return back()->withErrors(['uid' => $exception->getMessage()]);

            return response()->json([
                'message' => $exception->getMessage(),
                'errors' => ['uid' => [$exception->getMessage()]],
                'error_code' => RfidUidConflictException::ERROR_CODE,
            ], 422);
        });

        $exceptions->render(function (ValidationException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'message' => $exception->getMessage(),
                'code' => 'VALIDATION_ERROR',
                'errors' => $exception->errors(),
            ], 422);
        });

        $exceptions->render(function (AuthenticationException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'message' => 'Authentication required.',
                'code' => 'UNAUTHENTICATED',
            ], 401);
        });

        $exceptions->render(function (AccessDeniedHttpException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'message' => 'Anda tidak memiliki izin untuk tindakan ini.',
                'code' => 'FORBIDDEN',
            ], 403);
        });
    })->create();
