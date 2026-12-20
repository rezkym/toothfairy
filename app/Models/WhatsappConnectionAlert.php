<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Gangguan yang belum selesai (12-whatsapp-service/data.md, D-916). */
#[Fillable(['session_key', 'problem_since', 'alerted_at', 'recipient_ids'])]
class WhatsappConnectionAlert extends Model
{
    /** @return array{problem_since: 'immutable_datetime', alerted_at: 'immutable_datetime', recipient_ids: 'array'} */
    protected function casts(): array
    {
        return ['problem_since' => 'immutable_datetime', 'alerted_at' => 'immutable_datetime', 'recipient_ids' => 'array'];
    }
}
