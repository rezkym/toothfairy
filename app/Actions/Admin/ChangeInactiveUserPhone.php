<?php

namespace App\Actions\Admin;

use App\Actions\Auth\ChangePhone;
use App\Actions\Auth\WriteAccountWithSelfPatients;
use App\Enums\AccountStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * Superadmin mengganti nomor HP akun NONAKTIF [D-237 butir 2, DL-20, D-218, D-248]. Otorisasi (Superadmin, aturan sasaran D-220,
 * target nonaktif) diperiksa Policy `changePhone`; di sini status dibaca ulang di bawah kunci dan unik global dijaga DB.
 * Nomor lama bebas dipakai mendaftar sesudahnya. Nomor tidak pernah dicatat di audit (D-36); alasan dicatat.
 */
class ChangeInactiveUserPhone
{
    public function __construct(
        private readonly ChangePhone $changePhone,
        private readonly WriteAccountWithSelfPatients $writeAccountWithSelfPatients,
    ) {}

    /** @throws ValidationException */
    public function handle(User $target, string $phone, string $reason, User $actor): User
    {
        return $this->writeAccountWithSelfPatients->handle($target, function (User $account, Collection $selfPatients) use ($phone, $reason, $actor): User {
            if ($account->account_status !== AccountStatus::Inactive) {
                throw ValidationException::withMessages(['account_status' => trans('users.phone_requires_inactive')]);
            }

            try {
                $this->changePhone->writePhone($account, $selfPatients, $phone);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['phone' => trans('validation.unique', ['attribute' => trans('validation.attributes.phone')])]);
            }

            activity('auth')->causedBy($actor)->performedOn($account)->withProperties([
                'user_id' => $account->id,
                'result' => 'success',
                'method' => 'admin_change',
                'reason' => $reason,
            ])->log('change_phone');

            return $account;
        });
    }
}
