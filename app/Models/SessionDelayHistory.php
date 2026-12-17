<?php

namespace App\Models;

use App\Enums\SessionDelayAction;
use App\Enums\SessionDelayReason;
use Database\Factories\SessionDelayHistoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Riwayat jadwal mundur sesi (domains/03-schedule-sessions/data.md §session_delay_histories; D-544, D-706): data domain sesi, bukan
 * catatan aktivitas. Hanya ditambah; tidak ada jalur yang mengubah atau menghapus barisnya.
 */
#[Fillable(['appointment_session_id', 'action', 'old_minutes', 'new_minutes', 'reason', 'note', 'actor_user_id', 'applied_to_following_sessions'])]
class SessionDelayHistory extends Model
{
    /** @use HasFactory<SessionDelayHistoryFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /** @return array{action: SessionDelayAction::class, reason: SessionDelayReason::class, applied_to_following_sessions: 'boolean'} */
    protected function casts(): array
    {
        return [
            'action' => SessionDelayAction::class,
            'reason' => SessionDelayReason::class,
            'applied_to_following_sessions' => 'boolean',
        ];
    }

    /** @return BelongsTo<AppointmentSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(AppointmentSession::class, 'appointment_session_id');
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
