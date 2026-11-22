<?php

namespace App\Http\Requests\Admin;

use App\Models\ConsentText;
use Illuminate\Support\Facades\Gate;

class IndexConsentTextRequest extends SearchListRequest
{
    public function authorize(): bool
    {
        return Gate::authorize('viewAny', ConsentText::class)->allowed();
    }
}
