<?php

namespace App\Actions\Whatsapp;

use App\Enums\AccountStatus;
use App\Enums\WhatsappConnectionState;
use App\Integrations\WhatsappServiceClient;
use App\Integrations\WhatsappServiceStatus;
use App\Integrations\WhatsappServiceUnavailable;
use App\Models\Branch;
use App\Models\User;
use App\Models\WhatsappConnectionAlert;
use App\Notifications\WhatsappConnectionProblem;
use App\Notifications\WhatsappConnectionRestored;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/** Pantau gangguan layanan dan satu kejadian per nomor (domains/12-whatsapp-service/spec.md §4.15). */
class CheckWhatsappConnections
{
    public function __construct(
        private readonly WhatsappServiceClient $client,
        private readonly RecordWhatsappServiceOutage $recordServiceOutage,
        private readonly CloseWhatsappServiceOutage $closeServiceOutage,
    ) {}

    public function handle(): void
    {
        try {
            $sessions = $this->client->sessions();
        } catch (WhatsappServiceUnavailable $error) {
            Log::warning($error->errorCode);
            if ($error->isServiceNotAnswering()) {
                $this->runCheck(WhatsappConnectionAlert::SERVICE_KEY, $this->recordServiceOutage->handle(...));
            }

            throw $error;
        }

        $this->runCheck(WhatsappConnectionAlert::SERVICE_KEY, $this->closeServiceOutage->handle(...));
        $this->checkNumbers($sessions);
    }

    /** @param array<string, WhatsappServiceStatus> $sessions */
    private function checkNumbers(array $sessions): void
    {
        $targets = [];
        if (isset($sessions[WhatsappServiceClient::MAIN_SESSION])) {
            $targets[WhatsappServiceClient::MAIN_SESSION] = null;
        }
        foreach (Branch::query()->select(['id', 'name', 'timezone'])->get() as $branch) {
            $key = $this->client->branchSession($branch->id);
            if (isset($sessions[$key])) {
                $targets[$key] = $branch;
            }
        }

        $firstFailure = null;
        foreach ($targets as $key => $branch) {
            try {
                $this->runCheck($key, fn () => DB::transaction(fn () => $this->check($key, $branch, $sessions[$key]->state)));
            } catch (Throwable $error) {
                // Satu sesi yang gagal tidak menahan sesi lain; transaksinya batal sehingga dicoba lagi pada pemeriksaan berikutnya.
                $firstFailure ??= $error;
            }
        }

        // Sesi hilang dari daftar atau cabangnya sudah tidak ada, tanpa kabar pulih.
        WhatsappConnectionAlert::query()->whereNotIn('session_key', [WhatsappConnectionAlert::SERVICE_KEY, ...array_keys($targets)])->delete();

        if ($firstFailure !== null) {
            throw $firstFailure;
        }
    }

    private function runCheck(string $key, Closure $check): void
    {
        try {
            $check();
        } catch (Throwable $error) {
            Log::warning('whatsapp.connection_alert_failed', ['session' => $key, 'error' => $error::class]);

            throw $error;
        }
    }

    /**
     * Satu transaksi per sesi: tanda peringatan dan lonceng tersimpan atau batal bersama (D-947,
     * domains/09-notifications/spec.md §4.2 butir 1).
     */
    private function check(string $key, ?Branch $branch, WhatsappConnectionState $state): void
    {
        $alert = WhatsappConnectionAlert::query()->lockForUpdate()->where('session_key', $key)->first();

        if ($state === WhatsappConnectionState::Connected) {
            if ($alert !== null) {
                $this->restore($alert, $branch);
            }
        } elseif ($alert === null) {
            WhatsappConnectionAlert::create(['session_key' => $key, 'problem_since' => now()]);
        } elseif ($alert->alerted_at === null && $alert->hasPassedThreshold()) {
            $this->warn($alert, $branch);
        }
    }

    private function warn(WhatsappConnectionAlert $alert, ?Branch $branch): void
    {
        $recipients = $this->recipients($branch);
        $alert->update(['alerted_at' => now(), 'recipient_ids' => $recipients->pluck('id')->values()->all()]);
        Notification::send($recipients, new WhatsappConnectionProblem($branch, $alert->problem_since));
    }

    /**
     * Lonceng pulih hanya ke penerima peringatan yang saat pulih akunnya masih ada, aktif, dan masih berhak mengelola nomor itu; orang yang baru
     * berhak sesudah peringatan tidak ikut (domains/09-notifications/spec.md §4.9 butir 3 dan 5). Tanpa penerima tersisa, tanpa lonceng dan tanpa galat.
     */
    private function restore(WhatsappConnectionAlert $alert, ?Branch $branch): void
    {
        $alert->delete();
        if ($alert->alerted_at !== null) {
            $original = User::query()->with(['roles.permissions', 'permissions', 'adminBranches'])
                ->whereKey($alert->recipient_ids)->where('account_status', AccountStatus::Active)->get();

            Notification::send($this->entitled($original, $branch), new WhatsappConnectionRestored($branch));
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

        return $this->entitled($query->get(), $branch);
    }

    /**
     * @param  Collection<int, User>  $users
     * @return Collection<int, User>
     */
    private function entitled(Collection $users, ?Branch $branch): Collection
    {
        return $users->filter(fn (User $user): bool => $branch === null
            ? $user->can('manage-whatsapp-main')
            : $user->can('manage-whatsapp-branch', $branch))->values();
    }
}
