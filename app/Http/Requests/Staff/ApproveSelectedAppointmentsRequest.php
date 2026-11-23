<?php

namespace App\Http\Requests\Staff;

use App\Models\Appointment;
use Illuminate\Support\Facades\Gate;

class ApproveSelectedAppointmentsRequest extends SelectedAppointmentsRequest
{
    public function authorize(): bool
    {
        return Gate::authorize('viewAny', Appointment::class)->allowed();
    }
}
