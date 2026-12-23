<?php

namespace App\Models;

use App\Enums\AppointmentStatus;
use App\Enums\AppointmentWhatsappType;
use App\Enums\WhatsappRecipientRole;
use Database\Factories\AppointmentWhatsappMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kaitan satu pesan WhatsApp pemberitahuan: `request_id` → pendaftaran, jenis perubahan, peran penerima, dan potret jadwal saat dikirim
 * (domains/09-notifications/data.md §1.2, D-841). Tanpa isi pesan dan tanpa nomor lengkap; disimpan selamanya (D-851).
 */
#[Fillable([
    'request_id', 'appointment_id', 'type', 'recipient_role', 'destination_masked', 'sender', 'reason',
    'delay_minutes', 'session_delay_history_id', 'requested_by_user_id',
    'appointment_status', 'appointment_session_id', 'session_starts_at', 'session_ends_at', 'failure_notified_at',
])]
class AppointmentWhatsappMessage extends Model
{
    /** @use HasFactory<AppointmentWhatsappMessageFactory> */
    use HasFactory;

    /**
     * @return array{type: AppointmentWhatsappType::class, recipient_role: WhatsappRecipientRole::class, appointment_status: AppointmentStatus::class,
     *     delay_minutes: 'integer', session_delay_history_id: 'integer', session_starts_at: 'datetime', session_ends_at: 'datetime',
     *     failure_notified_at: 'datetime'}
     */
    protected function casts(): array
    {
        return [
            'type' => AppointmentWhatsappType::class,
            'recipient_role' => WhatsappRecipientRole::class,
            'delay_minutes' => 'integer',
            'session_delay_history_id' => 'integer',
            'appointment_status' => AppointmentStatus::class,
            'session_starts_at' => 'datetime',
            'session_ends_at' => 'datetime',
            'failure_notified_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Appointment, $this> */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /** @return BelongsTo<AppointmentSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(AppointmentSession::class, 'appointment_session_id');
    }

    /** @return BelongsTo<User, $this> */
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }
}
