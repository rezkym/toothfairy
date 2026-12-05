<?php

namespace App\Http\Controllers\Staff;

use App\Actions\MedicalFiles\UpdateMedicalFileVisibility;
use App\Actions\MedicalFiles\UploadMedicalFile;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\StoreMedicalFilesRequest;
use App\Http\Requests\Staff\UpdateMedicalFileVisibilityRequest;
use App\Models\Visit;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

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

    public function updateVisibility(UpdateMedicalFileVisibilityRequest $request, Media $media, UpdateMedicalFileVisibility $updateVisibility): RedirectResponse
    {
        $visible = $request->boolean('is_visible_to_patient');
        $visit = $updateVisibility->handle($media, $visible, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => trans($visible ? 'medical-files.file_visibility_shown' : 'medical-files.file_visibility_hidden', [
            'file' => $media->name, 'name' => $visit->patient->name,
        ])]);

        return back();
    }
}
