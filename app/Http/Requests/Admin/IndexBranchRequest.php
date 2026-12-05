<?php

namespace App\Http\Requests\Admin;

use App\Models\Branch;
use Illuminate\Support\Facades\Gate;

class IndexBranchRequest extends PagedSearchListRequest
{
    public function authorize(): bool
    {
        return Gate::authorize('viewAny', Branch::class)->allowed();
    }
}
