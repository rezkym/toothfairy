<?php

namespace App\Actions\Assistants;

use App\Enums\InviteStatus;
use App\Models\Doctor;
use App\Models\DoctorAssistantInvite;
use App\Models\DoctorBranch;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateAssistantInvite
{
    public const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public const CODE_LENGTH = 8;

    /**
     * Tanpa `$doctor`: dokter pemilik `$actor` (jalur dokter); dengan `$doctor`: undangan untuk dokter itu oleh Admin cabang [D-628 butir 1].
     *
     * @param  array{branch_id: int, valid_days: int}  $attributes
     */
    public function handle(array $attributes, User $actor, ?Doctor $doctor = null): string
    {
        $doctorId = ($doctor ?? $actor->doctor()->firstOrFail())->id;

        return DB::transaction(function () use ($attributes, $actor, $doctorId): string {
            // D-1065: kunci dokter sebelum praktik dan sebelum bacaan biasa membuka snapshot.
            $doctor = Doctor::query()->sharedLock()->findOrFail($doctorId);
            $practice = DoctorBranch::query()->where('doctor_id', $doctor->id)
                ->where('branch_id', $attributes['branch_id'])->lockForUpdate()->first();
            if (! $doctor->is_active || ! $practice?->is_active || ! $practice->branch()->where('is_active', true)->exists()) {
                throw ValidationException::withMessages(['branch_id' => trans('assistants.unavailable_branch')]);
            }

            $code = $this->generateCode();
            $invite = DoctorAssistantInvite::query()->create([
                'doctor_id' => $doctor->id, 'branch_id' => $attributes['branch_id'], 'created_by_user_id' => $actor->id,
                'code_hash' => hash('sha256', $code), 'expires_at' => now()->addDays($attributes['valid_days']),
                'max_uses' => config('clinic.invite_max_uses'), 'used_count' => 0, 'status' => InviteStatus::Pending,
            ]);
            activity('access')->causedBy($actor)->performedOn($invite)->withProperties([
                'giver_user_id' => $actor->id, 'receiver_user_id' => null,
                'scope' => ['doctor_id' => $invite->doctor_id, 'branch_id' => $invite->branch_id, 'invite_id' => $invite->id, 'assignment_id' => null],
                'before' => ['status' => null], 'after' => ['status' => $invite->status->value],
            ])->log('create_assistant_invite');

            return $code;
        });
    }

    private function generateCode(): string
    {
        $code = '';
        foreach (range(1, self::CODE_LENGTH) as $position) {
            $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
        }

        return $code;
    }
}
