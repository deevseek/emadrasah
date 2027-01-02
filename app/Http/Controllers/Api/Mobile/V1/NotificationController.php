<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Api\Mobile\V1\Concerns\ApiResponse;
use App\Http\Controllers\Api\Mobile\V1\Concerns\Paginates;
use App\Http\Resources\Mobile\NotificationResource;
use App\Services\Notification\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

class NotificationController extends Controller
{
    use ApiResponse;
    use Paginates;

    public function index(Request $request): JsonResponse
    {
        $result = $this->paginated(
            $request->user()->notifications()->when($request->boolean('unread'), fn ($query) => $query->whereNull('read_at')),
            $request,
            NotificationResource::class,
            20,
        );

        return response()->json($this->ok([
            'unread_count' => $request->user()->unreadNotifications()->count(),
            'notifications' => $result['data'],
        ], 'Daftar notifikasi berhasil diambil.', $result['meta']), 200);
    }

    public function latest(Request $request): JsonResponse
    {
        return response()->json($this->ok(
            app(NotificationService::class)->latest($request->user()),
            'Notifikasi terbaru berhasil diambil.',
        ), 200);
    }

    public function read(Request $request, DatabaseNotification $notification): JsonResponse
    {
        app(NotificationService::class)->markRead($request->user(), $notification);

        return response()->json($this->ok([
            'unread_count' => $request->user()->unreadNotifications()->count(),
        ], 'Notifikasi ditandai dibaca.'), 200);
    }

    public function readAll(Request $request): JsonResponse
    {
        app(NotificationService::class)->markAllRead($request->user());

        return response()->json($this->ok([
            'unread_count' => 0,
        ], 'Semua notifikasi telah ditandai dibaca.'), 200);
    }
}