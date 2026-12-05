<?php

namespace App\Http\Controllers\Staff;

use App\Actions\Schedules\UpdateDoctorLateTolerance;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\UpdateDoctorLateToleranceRequest;
use App\Models\Doctor;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class DoctorSettingController extends Controller
{
    public function update(UpdateDoctorLateToleranceRequest $request, Doctor $doctor, UpdateDoctorLateTolerance $updateDoctorLateTolerance): RedirectResponse
    {
        $updateDoctorLateTolerance->handle($doctor, $request->integer('late_after_minutes'), $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => trans('doctor-settings.updated')]);

        return back();
    }
}
