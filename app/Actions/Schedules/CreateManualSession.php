<?php

namespace App\Actions\Schedules;

use App\Models\AppointmentSession;
use App\Models\User;

class CreateManualSession
{
    public function __construct(private readonly SaveSession $saveSession) {}

    /** @param array<string, mixed> $attributes */
    public function handle(array $attributes, User $actor): AppointmentSession
    {
        return $this->saveSession->handle(null, $attributes, $actor);
    }
}
