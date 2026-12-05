<?php

namespace App\Http\Resources;

use App\Models\ConsentText;
use Illuminate\Http\Request;

/** @mixin ConsentText */
class ConsentTextDetailResource extends ConsentTextResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [...parent::toArray($request), 'body' => $this->body];
    }
}
