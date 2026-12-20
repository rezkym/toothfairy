<?php

declare(strict_types=1);

namespace App\Actions\Whatsapp;

use App\Enums\WhatsappConnectionState;
use App\Integrations\WhatsappServiceClient;
use App\Models\Branch;
use App\Models\User;
use App\Models\WhatsappConnectionAlert;
use App\Notifications\WhatsappConnectionProblem;
use App\Notifications\WhatsappConnectionRestored;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/** Pantau satu kejadian per sesi dari pembacaan yang berhasil (12-whatsapp-service §4.15, D-915..D-919). */
class CheckWhatsappConnections
{
    /** 12-whatsapp-service/spec.md §4.15, D-482. */
    public const int PROBLEM_THRESHOLD_MINUTES = 3;

    public function __construct(private readonly WhatsappServiceClient $client) {}

    public function handle(): void
    {
        $sessions = $this->client->sessions();
        $ids = [];
        foreach (array_keys($sessions) as $key) {
            if (preg_match('/^branch:([1-9][0-9]*)$/D', (string) $key, $matches)) {
                $ids[] = (int) $matches[1];
            }
        }

        $targets = [];
        if (isset($sessions[WhatsappServiceClient::MAIN_SESSION])) {
            $targets[WhatsappServiceClient::MAIN_SESSION] = null;
        }
        foreach (Branch::query()->whereIn('id', $ids)->get() as $branch) {
            $key = $this->client->branchSession($branch->id);
            if (isset($sessions[$key])) {
                $targets[$key] = $branch;
            }
        }

        DB::transaction(function () use ($targets, $sessions): void {
            $open = WhatsappConnectionAlert::query()->lockForUpdate()->get()->keyBy('session_key');
            foreach ($targets as $key => $branch) {
                $alert = $open->pull($key);
                if ($sessions[$key]->state === WhatsappConnectionState::Connected) {
                    if ($alert !== null) {
                        $this->restore($alert, $branch);
                    }
                } elseif ($alert === null) {
                    WhatsappConnectionAlert::create(['session_key' => $key, 'problem_since' => now()]);
                } elseif ($alert->alerted_at === null && now()->greaterThan($alert->problem_since->addMinutes(self::PROBLEM_THRESHOLD_MINUTES))) {
                    $this->warn($alert, $branch);
                }
            }

            // Sesi hilang dari daftar atau cabangnya sudah tidak ada, tanpa kabar pulih.
            if ($open->isNotEmpty()) {
                WhatsappConnectionAlert::query()->whereKey($open->pluck('id')->all())->delete();
            }
        });
    }

    private function warn(WhatsappConnectionAlert $alert, ?Branch $branch): void
    {
        $recipients = $this->recipients($branch);
        $alert->update(['alerted_at' => now(), 'recipient_ids' => $recipients->pluck('id')->values()->all()]);
        $notification = new WhatsappConnectionProblem($branch, $alert->problem_since);
        DB::afterCommit(fn () => Notification::send($recipients, $notification));
    }

    private function restore(WhatsappConnectionAlert $alert, ?Branch $branch): void
    {
        $alert->delete();
        if ($alert->alerted_at !== null) {
            $recipients = User::query()->whereKey($alert->recipient_ids)->get();
            $notification = new WhatsappConnectionRestored($branch);
            DB::afterCommit(fn () => Notification::send($recipients, $notification));
        }
    }

    /** @return Collection<int, User> */
    private function recipients(?Branch $branch): Collection
    {
        $query = User::query()->with(['roles.permissions', 'permissions', 'adminBranches'])->role('superadmin');
        if ($branch !== null) {
            $query->orWhere(fn (Builder $users) => $users->role('admin')
                ->whereHas('adminBranches', fn (Builder $branches) => $branches->whereKey($branch->id)));
        }

        return $query->get()->filter(fn (User $user): bool => $branch === null
            ? $user->can('manage-whatsapp-main')
            : $user->can('manage-whatsapp-branch', $branch));
    }
}
