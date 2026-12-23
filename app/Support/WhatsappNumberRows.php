<?php

namespace App\Support;

use App\Integrations\WhatsappServiceClient;
use App\Integrations\WhatsappServiceStatus;
use App\Models\Branch;
use App\Models\User;

/**
 * Baris tabel nomor WhatsApp di `admin/whatsapp` [D-883, D-884, D-886]: nomor utama (hanya bila `$includeMain`) lalu cabang urut
 * `name`, `id`. Superadmin menerima semua cabang; Admin cabang hanya cabang yang ia pegang. Cabang tanpa sesi di layanan tampil
 * "Belum diatur"; kunci sesi layanan untuk cabang yang tidak tampil diabaikan. Whitelist: tanpa nomor penuh, QR, atau data pasien.
 */
class WhatsappNumberRows
{
    public const string NOT_CONFIGURED = 'not_configured';

    public function __construct(
        private readonly WhatsappServiceClient $whatsappServiceClient,
        private readonly WhatsappStatusData $statusData,
    ) {}

    /**
     * @param  array<string, WhatsappServiceStatus>  $sessions
     * @return list<array<string, mixed>>
     */
    public function handle(User $user, bool $includeMain, array $sessions): array
    {
        $branches = Branch::query()->select(['id', 'name'])->orderBy('name')->orderBy('id')
            ->when(! $includeMain, fn ($query) => $query->whereIn('id', $user->adminBranches->modelKeys()))
            ->get();
        $targets = $branches->map(fn (Branch $branch): array => ['key' => $this->whatsappServiceClient->branchSession($branch->id), 'branch' => $branch])->all();

        if ($includeMain) {
            array_unshift($targets, ['key' => WhatsappServiceClient::MAIN_SESSION, 'branch' => null]);
        }

        $failures = $this->statusData->failuresBySender(array_column($targets, 'key'));

        return array_values(array_map(
            fn (array $target): array => $this->row($target['key'], $target['branch'], $sessions[$target['key']] ?? null, $failures[$target['key']] ?? 0),
            $targets,
        ));
    }

    /** @return array<string, mixed> */
    private function row(string $key, ?Branch $branch, ?WhatsappServiceStatus $status, int $failures): array
    {
        return [
            'session' => $key,
            'name' => $branch === null ? trans('whatsapp.main_number_label') : $branch->name,
            'branch' => $branch === null ? null : ['id' => $branch->id, 'name' => $branch->name],
            'phone_masked' => $status?->account?->phone === null ? null : PhoneNumber::mask($status->account->phone),
            'account_name' => $status?->account?->name,
            'state' => $status === null ? self::NOT_CONFIGURED : $status->state->value,
            'state_label' => $status === null ? trans('whatsapp.state_not_configured') : $status->state->label(),
            'last_connected_at' => $status?->lastConnectedAt?->toISOString(),
            'failures_24h' => $status === null ? null : $failures,
        ];
    }
}
