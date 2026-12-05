<?php

namespace App\Actions\Admin;

use App\Models\Doctor;
use App\Models\User;
use App\Support\TemporaryPassword;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class CreateDoctor
{
    /** @param array<string, mixed> $attributes */
    public function handle(array $attributes, User $actor): Doctor
    {
        return DB::transaction(function () use ($attributes, $actor): Doctor {
            $user = User::query()->create([
                ...Arr::only($attributes, ['name', 'phone']),
                'password' => TemporaryPassword::VALUE,
                'must_change_password' => true,
            ]);
            $user->assignRole('doctor');

            $doctor = Doctor::query()->create([
                ...Arr::only($attributes, ['display_name', 'speciality']),
                'user_id' => $user->id,
            ]);
            $doctor->branches()->attach($attributes['branch_ids']);

            $this->recordAccountCreation($user, $actor);
            $this->recordRoleAssignment($doctor, $user, $actor, $attributes['branch_ids']);

            return $doctor->refresh();
        });
    }

    private function recordAccountCreation(User $user, User $actor): void
    {
        activity('auth')->causedBy($actor)->performedOn($user)->withProperties([
            'user_id' => $user->id, 'result' => 'success', 'method' => 'admin_doctor',
        ])->log('create_temporary_account');
    }

    /** @param array<int, int> $branchIds */
    private function recordRoleAssignment(Doctor $doctor, User $user, User $actor, array $branchIds): void
    {
        activity('access')->causedBy($actor)->performedOn($user)->withProperties([
            'giver_user_id' => $actor->id,
            'receiver_user_id' => $user->id,
            'scope' => ['doctor_id' => $doctor->id, 'branch_ids' => $branchIds],
            'before' => ['roles' => []],
            'after' => ['roles' => ['doctor']],
        ])->log('assign_role');
    }
}
