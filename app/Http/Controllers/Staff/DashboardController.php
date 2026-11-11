<?php

namespace App\Http\Controllers\Staff;

use App\Enums\AppointmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\DashboardPendingApprovalsResource;
use App\Models\Appointment;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $count = Appointment::query()->operableBy($request->user())
            ->where('status', AppointmentStatus::PendingApproval)->prioritySessions()->count();

        return Inertia::render('staff/dashboard', DashboardPendingApprovalsResource::make($count)->resolve($request));
    }
}
