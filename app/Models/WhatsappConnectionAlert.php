<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Gangguan yang belum selesai (domains/12-whatsapp-service/data.md §1, D-916). */
#[Fillable(['session_key', 'problem_since', 'alerted_at', 'recipient_ids'])]
class WhatsappConnectionAlert extends Model
{
    public const string SERVICE_KEY = 'service';

    // domains/12-whatsapp-service/spec.md §4.15.
    private const int PROBLEM_THRESHOLD_MINUTES = 3;

    public function hasPassedThreshold(): bool
    {
        return now()->greaterThan($this->problem_since->addMinutes(self::PROBLEM_THRESHOLD_MINUTES));
    }

    /** @return array{problem_since: 'immutable_datetime', alerted_at: 'immutable_datetime', recipient_ids: 'array'} */
    protected function casts(): array
    {
        return ['problem_since' => 'immutable_datetime', 'alerted_at' => 'immutable_datetime', 'recipient_ids' => 'array'];
    }
}
