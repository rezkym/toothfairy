<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Auth\IssueManualPasswordReset;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreUserPasswordResetRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class UserPasswordResetController extends Controller
{
    /** Kode dikembalikan sekali lewat JSON 201 tanpa session/flash/props (D-83 pola, D-204). */
    public function store(StoreUserPasswordResetRequest $request, User $user, IssueManualPasswordReset $issueManualPasswordReset): JsonResponse
    {
        $code = $issueManualPasswordReset->handle(
            $user, $request->user(), $request->validated('verification_method'), $request->validated('reason'),
        );

        return response()->json([
            'code' => $code,
            'valid_minutes' => config()->integer('clinic.manual_reset_valid_minutes'),
            'toast' => ['type' => 'success', 'message' => trans('manual-reset.created')],
        ], 201, ['Cache-Control' => 'no-store']);
    }
}
