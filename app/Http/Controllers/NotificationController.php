<?php

namespace App\Http\Controllers;

use App\Http\Resources\NotificationUnreadCountResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class NotificationController extends Controller
{
    public function markAsRead(Request $request, string $notification): RedirectResponse
    {
        // D-159: relasi user menjadi otorisasi kepemilikan; UUID asing/hilang tetap 404.
        $request->user()->notifications()->findOrFail($notification)->markAsRead();

        return $this->redirectWithUnreadCount($request);
    }

    public function markAllAsRead(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return $this->redirectWithUnreadCount($request);
    }

    private function redirectWithUnreadCount(Request $request): RedirectResponse
    {
        Inertia::flash(NotificationUnreadCountResource::make($request->user()->unreadNotifications()->count())->resolve($request));

        return back();
    }
}
