<?php

namespace App\Actions\Admin;

use App\Actions\Auth\ChangePhone;
use App\Enums\AccountStatus;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Superadmin mengganti nomor HP akun NONAKTIF [D-237 butir 2, DL-20, D-218, D-248]. Otorisasi (Superadmin, aturan sasaran D-220,
 * target nonaktif) diperiksa Policy `changePhone`; di sini status dibaca ulang di bawah kunci dan unik global dijaga DB.
 * Nomor lama bebas dipakai mendaftar sesudahnya. Nomor tidak pernah dicatat di audit (D-36); alasan dicatat.
 */
class ChangeInactiveUserPhone
{
    public function __construct(private readonly ChangePhone $changePhone) {}

    /** @throws ValidationException */
    public function handle(User $target, string $phone, string $reason, User $actor): User
    {
        return DB::transaction(function () use ($target, $phone, $reason, $actor): User {
            $locked = User::query()->lockForUpdate()->findOrFail($target->id);

            if ($locked->account_status !== AccountStatus::Inactive) {
                throw ValidationException::withMessages(['account_status' => trans('users.phone_requires_inactive')]);
            }

            try {
                $this->changePhone->applyPhone($locked, $phone);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['phone' => trans('validation.unique', ['attribute' => trans('validation.attributes.phone')])]);
            }

            activity('auth')->causedBy($actor)->performedOn($locked)->withProperties([
                'user_id' => $locked->id,
                'result' => 'success',
                'method' => 'admin_change',
                'reason' => $reason,
            ])->log('change_phone');

            return $locked;
        });
    }
}
