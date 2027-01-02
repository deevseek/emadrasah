<?php

declare(strict_types=1);

namespace App\Services\Notification;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Pagination\LengthAwarePaginator;

class NotificationService
{
    public function paginate(User $user, Request $request, int $perPage = 20): LengthAwarePaginator
    {
        return $user->notifications()
            ->when($request->boolean('unread'), fn ($query) => $query->whereNull('read_at'))
            ->latest()
            ->paginate(max(1, min(100, $perPage)));
    }

    public function latest(User $user): array
    {
        $notifications = $user->notifications()
            ->limit(10)
            ->get()
            ->map(fn (DatabaseNotification $notification): array => [
                'id' => $notification->id,
                'module' => $notification->data['module_label'] ?? 'Sistem',
                'message' => $notification->data['message'] ?? 'Terdapat pembaruan.',
                'actor' => $notification->data['actor'] ?? null,
                'url' => $notification->data['url'] ?? url('/notifications'),
                'created_at' => $notification->created_at?->toIso8601String(),
                'read' => $notification->read_at !== null,
            ]);

        return [
            'unread_count' => $user->unreadNotifications()->count(),
            'notifications' => $notifications,
        ];
    }

    public function markRead(User $user, DatabaseNotification $notification): void
    {
        abort_unless(
            $notification->notifiable_type === $user::class
                && (int) $notification->notifiable_id === (int) $user->id,
            404,
        );

        $notification->markAsRead();
    }

    public function markAllRead(User $user): int
    {
        return $user->unreadNotifications()->update(['read_at' => now()]);
    }
}