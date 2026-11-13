<?php

namespace App\Http\Controllers\Staff;

use App\Actions\Auth\IssueManualPasswordReset;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\StorePatientPasswordResetRequest;
use App\Models\Patient;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class PatientPasswordResetController extends Controller
{
    /** Kode dikembalikan sekali lewat JSON 201 tanpa session/flash/props (D-83 pola, D-204). */
    public function store(StorePatientPasswordResetRequest $request, Patient $patient, IssueManualPasswordReset $issueManualPasswordReset): JsonResponse
    {
        $owner = $patient->accountUser
            ?? throw ValidationException::withMessages(['account' => trans('manual-reset.account_missing')]);

        $code = $issueManualPasswordReset->handle(
            $owner, $request->user(), $request->validated('verification_method'), $request->validated('reason'),
        );

        return response()->json([
            'code' => $code,
            'valid_minutes' => config()->integer('clinic.manual_reset_valid_minutes'),
            'toast' => ['type' => 'success', 'message' => trans('manual-reset.created')],
        ], 201, ['Cache-Control' => 'no-store']);
    }
}
