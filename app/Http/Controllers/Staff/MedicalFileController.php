<?php

namespace App\Http\Controllers\Staff;

use App\Actions\MedicalFiles\UploadMedicalFile;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\StoreMedicalFilesRequest;
use App\Models\Visit;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class MedicalFileController extends Controller
{
    public function store(StoreMedicalFilesRequest $request, Visit $visit, UploadMedicalFile $uploadMedicalFile): RedirectResponse
    {
        $files = array_values($request->validated('files'));
        $uploaded = $uploadMedicalFile->handle($visit, $files, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => trans('medical-files.uploaded', [
            'count' => count($files), 'name' => $uploaded->patient->name,
        ])]);

        return back();
    }
}
