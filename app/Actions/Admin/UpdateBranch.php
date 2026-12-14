<?php

namespace App\Actions\Admin;

use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateBranch
{
    /** Field yang dapat diubah; Admin cabang hanya nama, alamat, dan nomor kontak [D-244 P2, D-611]. */
    public const FIELDS = ['name', 'address', 'contact_phone', 'timezone', 'is_active'];

    public const ADMIN_FIELDS = ['name', 'address', 'contact_phone'];

    /** @param array<string, mixed> $attributes */
    public function handle(Branch $branch, array $attributes, User $actor): Branch
    {
        return DB::transaction(function () use ($branch, $attributes, $actor): Branch {
            $locked = Branch::query()->lockForUpdate()->findOrFail($branch->id);
            $before = $locked->auditValues();
            $allowed = $actor->isBranchScopedAdmin() ? self::ADMIN_FIELDS : self::FIELDS;

            $this->ensureTimezoneUnlocked($locked, Arr::only($attributes, $allowed));

            $locked->update(Arr::only($attributes, $allowed));
            $contactPhoneChanged = $locked->wasChanged('contact_phone');
            $after = $locked->refresh()->auditValues();

            if ($before !== $after || $contactPhoneChanged) {
                activity('branches')->causedBy($actor)->performedOn($locked)->withProperties([
                    'branch_id' => $locked->id, 'before' => $before, 'after' => $after,
                    // D-612: nomor tidak pernah masuk audit; hanya penanda bahwa nomor berubah.
                    ...($contactPhoneChanged ? ['contact_phone_changed' => true] : []),
                ])->log('update_branch');
            }

            return $locked;
        });
    }

    /**
     * Zona hanya boleh diganti bila cabang tidak punya sesi yang belum berakhir, status apa pun
     * termasuk Dibatalkan [D-497, D-519, D-607]. Dipanggil setelah cabang dikunci.
     *
     * @param  array<string, mixed>  $changes
     */
    private function ensureTimezoneUnlocked(Branch $branch, array $changes): void
    {
        if (! isset($changes['timezone']) || $changes['timezone'] === $branch->timezone) {
            return;
        }

        $hasUpcomingSession = AppointmentSession::query()
            ->where('branch_id', $branch->id)
            ->where('ends_at', '>', now('UTC'))
            ->exists();

        if ($hasUpcomingSession) {
            throw ValidationException::withMessages(['timezone' => trans('branches.timezone_locked')]);
        }
    }
}
