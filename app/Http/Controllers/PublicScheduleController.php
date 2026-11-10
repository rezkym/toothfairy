<?php

namespace App\Http\Controllers;

use App\Http\Requests\PublicScheduleRequest;
use App\Http\Resources\PublicScheduleResource;
use App\Models\AppointmentSession;
use Illuminate\Database\Eloquent\Collection;
use Inertia\Inertia;
use Inertia\Response;

class PublicScheduleController extends Controller
{
    public function index(PublicScheduleRequest $request): Response
    {
        return Inertia::render('public/schedule', (new PublicScheduleResource($request, $this->sessions($request)))->resolve($request));
    }

    /** @return Collection<int, AppointmentSession> */
    private function sessions(PublicScheduleRequest $request): Collection
    {
        if ($request->branch() === null || $request->doctors()->isEmpty()) {
            return new Collection;
        }

        return AppointmentSession::query()->forBookingWindow($request->branch(), $request->doctors(), $request->bookingWindow())->get();
    }
}
