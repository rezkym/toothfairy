<?php

namespace App\Http\Controllers\Polling;

use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationUnreadCountResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationCountController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(NotificationUnreadCountResource::make($request->user()->unreadNotifications()->count())->resolve($request));
    }
}
