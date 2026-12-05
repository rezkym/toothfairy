<?php

namespace App\Http\Requests\Admin;

use App\Models\Doctor;
use Illuminate\Support\Facades\Gate;

class IndexDoctorRequest extends PagedSearchListRequest
{
    public function authorize(): bool
    {
        return Gate::authorize('viewAny', Doctor::class)->allowed();
    }
}
