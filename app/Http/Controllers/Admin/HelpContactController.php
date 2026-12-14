<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\UpdateHelpContact;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateHelpContactRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class HelpContactController extends Controller
{
    public function update(UpdateHelpContactRequest $request, UpdateHelpContact $updateHelpContact): RedirectResponse
    {
        $updateHelpContact->handle($request->validated(), $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => trans('system-settings.saved')]);

        return to_route('admin.settings.index');
    }
}
