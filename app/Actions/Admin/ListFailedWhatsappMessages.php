<?php

namespace App\Actions\Admin;

use App\Enums\WhatsappDeliveryState;
use App\Models\AppointmentWhatsappMessage;
use App\Models\User;
use App\Models\WhatsappDeliveryAttempt;
use App\Support\ListPagination;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class ListFailedWhatsappMessages
{
    public function __construct(private readonly ResendAppointmentWhatsapp $resend) {}

    /** @return LengthAwarePaginator<int,AppointmentWhatsappMessage> */
    public function handle(User $user, bool $isSuperadmin, int $perPage = ListPagination::PER_PAGE): LengthAwarePaginator
    {
        $latest = WhatsappDeliveryAttempt::query()->failedFinalNotifications()->select('id')->whereColumn('request_id', 'appointment_whatsapp_messages.request_id')
            ->latest()->orderByDesc('id')->limit(1);
        $newer = AppointmentWhatsappMessage::query()->from('appointment_whatsapp_messages as newer')->select('newer.id')
            ->whereColumn('newer.appointment_id', 'appointment_whatsapp_messages.appointment_id')
            ->whereColumn('newer.recipient_role', 'appointment_whatsapp_messages.recipient_role')
            ->whereColumn('newer.id', '>', 'appointment_whatsapp_messages.id')->limit(1);

        $query = AppointmentWhatsappMessage::query()->with(['session.branch', 'appointment.session', 'appointment.patient.accountUser'])
            ->join('whatsapp_delivery_attempts as attempt', 'attempt.request_id', '=', 'appointment_whatsapp_messages.request_id')
            ->where('attempt.id', '=', $latest)
            ->select(['appointment_whatsapp_messages.*', 'attempt.delivery_state', 'attempt.attempt_number', 'attempt.created_at as failed_at'])
            ->selectSub($newer, 'newer_id')->withCasts(['failed_at' => 'datetime', 'delivery_state' => WhatsappDeliveryState::class])
            ->orderByDesc('attempt.created_at')->orderByDesc('attempt.id');
        if (! $isSuperadmin) {
            $ids = $user->loadMissing('adminBranches')->adminBranches->modelKeys();
            $query->whereHas('session', fn (Builder $session) => $session->whereIn('branch_id', $ids));
        }
        $page = $query->paginate($perPage)->withQueryString();
        foreach ($page as $link) {
            $link->setAttribute('resend_blocked', $this->resend->blockedReason($link, $link->getAttribute('newer_id') !== null));
        }

        return $page;
    }
}
