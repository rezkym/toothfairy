<?php

namespace App\Actions\Admin;

use App\Enums\AppointmentWhatsappType;
use App\Enums\WhatsappDeliveryState;
use App\Enums\WhatsappResendRejection;
use App\Models\AppointmentSession;
use App\Models\AppointmentWhatsappMessage;
use App\Models\SessionDelayHistory;
use App\Models\User;
use App\Models\WhatsappDeliveryAttempt;
use App\Support\AppointmentWhatsappValidity;
use App\Support\ListPagination;
use App\Support\SessionDelayNotice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class ListFailedWhatsappMessages
{
    public function __construct(private readonly AppointmentWhatsappValidity $validity) {}

    /** @return LengthAwarePaginator<int,AppointmentWhatsappMessage> */
    public function handle(User $user, bool $isSuperadmin, int $perPage = ListPagination::PER_PAGE): LengthAwarePaginator
    {
        $latest = WhatsappDeliveryAttempt::query()->failedFinalNotifications()->select('id')->whereColumn('request_id', 'appointment_whatsapp_messages.request_id')
            ->latest()->orderByDesc('id')->limit(1);
        $newer = AppointmentWhatsappMessage::query()->from('appointment_whatsapp_messages as newer')->select('newer.id')
            ->whereColumn('newer.appointment_id', 'appointment_whatsapp_messages.appointment_id')
            ->whereColumn('newer.recipient_role', 'appointment_whatsapp_messages.recipient_role')
            ->where(function (Builder $groups): void {
                foreach (AppointmentWhatsappType::replacementGroups() as $types) {
                    $groups->orWhere(fn (Builder $pair) => $pair->whereIn('appointment_whatsapp_messages.type', $types)->whereIn('newer.type', $types));
                }
            })
            ->whereColumn('newer.id', '>', 'appointment_whatsapp_messages.id')->limit(1);

        $query = AppointmentWhatsappMessage::query()->with(['session.branch', 'appointment.session', 'appointment.patient.accountUser'])
            ->join('whatsapp_delivery_attempts as attempt', 'attempt.request_id', '=', 'appointment_whatsapp_messages.request_id')
            ->where('attempt.id', '=', $latest)
            ->select(['appointment_whatsapp_messages.*', 'attempt.delivery_state', 'attempt.attempt_number', 'attempt.error_code', 'attempt.created_at as failed_at'])
            ->selectSub($newer, 'newer_id')->withCasts(['failed_at' => 'datetime', 'delivery_state' => WhatsappDeliveryState::class])
            ->orderByDesc('attempt.created_at')->orderByDesc('attempt.id');
        if (! $isSuperadmin) {
            $ids = $user->loadMissing('adminBranches')->adminBranches->modelKeys();
            $query->whereHas('session', fn (Builder $session) => $session->whereIn('branch_id', $ids));
        }
        $page = $query->paginate($perPage)->withQueryString();
        $delayed = $page->getCollection()->filter(fn (AppointmentWhatsappMessage $link) => $link->type === AppointmentWhatsappType::SessionDelayed);
        $current = [];
        if ($delayed->isNotEmpty()) {
            $histories = SessionDelayHistory::query()->whereKey($delayed->pluck('session_delay_history_id')->all())->get();
            $sessions = new Collection($delayed->map(fn (AppointmentWhatsappMessage $link): AppointmentSession => $link->session)->unique('id')->values()->all());
            $sessions->loadCount(AppointmentSession::unservedCount());
            $current = SessionDelayNotice::currentHistoryIds($histories, $sessions, now('UTC'));
        }
        $now = now('UTC');
        foreach ($page as $link) {
            $reason = $this->validity->reason(
                $link,
                $link->getAttribute('newer_id') !== null,
                in_array($link->getAttribute('session_delay_history_id'), $current, true),
                $now,
                outcomeFollowsSchedule: true,
                queuedPhone: null,
            );
            $link->setAttribute('resend_blocked', $reason === null ? null : WhatsappResendRejection::fromReason($reason));
        }

        return $page;
    }
}
