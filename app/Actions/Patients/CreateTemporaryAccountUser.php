<?php

namespace App\Actions\Patients;

use App\Enums\AccountStatus;
use App\Models\User;
use App\Support\PhoneNumber;
use App\Support\TemporaryPassword;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Inti pembuatan akun pasien sementara oleh petugas [D-127]: validasi nama/HP (HP ternormalisasi D-49, unik global
 * termasuk nonaktif), akun Active role patient dengan password konstanta sementara + wajib ganti, serta audit
 * `auth/create_temporary_account` dan `access/assign_role`. Tanpa transaksi sendiri dan tanpa pemeriksaan izin:
 * pemanggil (walk-in D-127, pindah ke akun baru D-145) mengunci, mengotorisasi, dan membungkusnya dalam satu transaksi.
 */
class CreateTemporaryAccountUser
{
    /** @param array<string, mixed> $attributes */
    public function handle(array $attributes, User $actor): User
    {
        $validated = Validator::make($attributes, [
            'name' => ['required', 'string', 'max:150'], 'phone' => ['required', 'string'],
        ])->validate();
        $phone = PhoneNumber::normalize($validated['phone']);
        Validator::make(['phone' => $phone], ['phone' => [Rule::unique('users', 'phone')]])->validate();
        $user = $this->createUser($validated['name'], $phone);
        $user->assignRole('patient');
        $this->recordCreation($user, $actor);

        return $user;
    }

    private function createUser(string $name, string $phone): User
    {
        try {
            return User::query()->create([
                'name' => $name, 'phone' => $phone, 'password' => TemporaryPassword::VALUE,
                'account_status' => AccountStatus::Active, 'must_change_password' => true,
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            if (! str_contains($exception->getMessage(), 'users_phone_unique')) {
                throw $exception;
            }
            throw ValidationException::withMessages(['phone' => __('validation.unique', ['attribute' => __('validation.attributes.phone')])]);
        }
    }

    private function recordCreation(User $user, User $actor): void
    {
        activity('auth')->causedBy($actor)->performedOn($user)->withProperties([
            'user_id' => $user->id, 'result' => 'success', 'method' => 'staff_patient',
        ])->log('create_temporary_account');
        activity('access')->causedBy($actor)->performedOn($user)->withProperties([
            'giver_user_id' => $actor->id, 'receiver_user_id' => $user->id,
            'scope' => ['account_user_id' => $user->id], 'before' => ['roles' => []], 'after' => ['roles' => ['patient']],
        ])->log('assign_role');
    }
}
