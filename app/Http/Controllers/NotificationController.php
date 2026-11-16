<?php

namespace App\Http\Controllers;

use App\Actions\Notifications\MarkAllNotificationsAsRead;
use App\Actions\Notifications\MarkNotificationAsRead;
use App\Http\Resources\NotificationUnreadCountResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class NotificationController extends Controller
{
    public function markAsRead(Request $request, string $notification, MarkNotificationAsRead $markNotificationAsRead): RedirectResponse
    {
        $markNotificationAsRead->handle($request->user(), $notification);

        return $this->redirectWithUnreadCount($request);
    }

    public function markAllAsRead(Request $request, MarkAllNotificationsAsRead $markAllNotificationsAsRead): RedirectResponse
    {
        $markAllNotificationsAsRead->handle($request->user());

        return $this->redirectWithUnreadCount($request);
    }

    private function redirectWithUnreadCount(Request $request): RedirectResponse
    {
        Inertia::flash(NotificationUnreadCountResource::make($request->user()->unreadNotifications()->count())->resolve($request));

        return back();
    }
}
