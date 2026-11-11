<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NotificationUnreadCountResource extends JsonResource
{
    /** @return array{unread_count: int} */
    public function toArray(Request $request): array
    {
        return ['unread_count' => (int) $this->resource];
    }
}
