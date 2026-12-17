<?php

namespace App\Support;

use App\Enums\WhatsappConnectionState;
use App\Enums\WhatsappDeliveryState;
use App\Enums\WhatsappMessageKind;
use App\Integrations\WhatsappAccount;
use App\Models\WhatsappDeliveryAttempt;
use Illuminate\Support\Carbon;

/** Data ringkasan `admin/whatsapp` (D-241 butir 2–3): aturan Sehat/Bermasalah dan kegagalan OTP 24 jam di satu tempat. */
class WhatsappStatusData
{
    private const int FAILURE_WINDOW_HOURS = 24;

    /**
     * Sehat = layanan terjangkau dan Terhubung; selain itu Bermasalah dengan alasan. Nomor akun yang tidak diketahui
     * dan kegagalan OTP tidak mengubah status (hanya keterangan). `$state` null = layanan tidak dapat dihubungi.
     *
     * @return array{status: string, label: string, reason: string|null, reason_label: string|null}
     */
    public function summary(?WhatsappConnectionState $state): array
    {
        if ($state === WhatsappConnectionState::Connected) {
            return ['status' => 'healthy', 'label' => trans('whatsapp.summary_healthy_label'), 'reason' => null, 'reason_label' => null];
        }

        $reason = match ($state) {
            WhatsappConnectionState::Disconnected => 'disconnected',
            WhatsappConnectionState::NeedsPairing => 'needs_pairing',
            default => 'unreachable',
        };

        return [
            'status' => 'problem',
            'label' => trans('whatsapp.summary_problem_label'),
            'reason' => $reason,
            'reason_label' => trans("whatsapp.summary_reason_{$reason}"),
        ];
    }

    /**
     * Akun pengirim hanya bermakna saat Terhubung; selain itu null.
     *
     * @return array{phone: string|null, name: string|null}|null
     */
    public function account(?WhatsappConnectionState $state, ?WhatsappAccount $account): ?array
    {
        return $state === WhatsappConnectionState::Connected && $account !== null
            ? ['phone' => $account->phone, 'name' => $account->name]
            : null;
    }

    /**
     * Pengiriman OTP gagal (`failed`, `connection_disconnected`) dalam 24 jam terakhir (batas tepat 24 jam ikut); satu
     * agregasi SQL, tanpa data pasien.
     *
     * @return array{count: int, last_failed_at: string|null}
     */
    public function deliveryFailures(): array
    {
        $row = WhatsappDeliveryAttempt::query()
            ->where('kind', WhatsappMessageKind::Otp)
            ->whereIn('delivery_state', [WhatsappDeliveryState::Failed, WhatsappDeliveryState::ConnectionDisconnected])
            ->where('created_at', '>=', now()->subHours(self::FAILURE_WINDOW_HOURS))
            ->selectRaw('count(*) as failure_count, max(created_at) as last_failed_at')
            ->toBase()->first();

        return [
            'count' => (int) ($row->failure_count ?? 0),
            'last_failed_at' => isset($row->last_failed_at) ? Carbon::parse($row->last_failed_at, 'UTC')->toISOString() : null,
        ];
    }
}
