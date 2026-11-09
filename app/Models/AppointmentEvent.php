<?php

namespace App\Models;

use App\Enums\AppointmentEventType;
use App\Enums\AppointmentStatus;
use Database\Factories\AppointmentEventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['appointment_id', 'event_type', 'from_status', 'to_status', 'from_sort_order', 'to_sort_order', 'actor_user_id', 'reason', 'occurred_at'])]
class AppointmentEvent extends Model
{
    /** @use HasFactory<AppointmentEventFactory> */
    use HasFactory;

    public $timestamps = false;

    /** @return array{event_type: class-string<AppointmentEventType>, from_status: class-string<AppointmentStatus>, to_status: class-string<AppointmentStatus>, occurred_at: 'datetime'} */
    protected function casts(): array
    {
        return [
            'event_type' => AppointmentEventType::class,
            'from_status' => AppointmentStatus::class,
            'to_status' => AppointmentStatus::class,
            'occurred_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Appointment, $this> */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }
}
