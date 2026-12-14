<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

/**
 * Opsi role untuk sheet dan filter `admin/users` [D-213].
 *
 * @property array{name: string, label: string, assignable: bool} $resource
 */
class AdminAccessOptionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return Arr::only($this->resource, ['name', 'label', 'assignable']);
    }
}
