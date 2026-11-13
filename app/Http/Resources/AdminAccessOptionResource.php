<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

/**
 * Opsi role atau izin untuk sheet `admin/users`; `assignable` hanya ada pada opsi role [D-213].
 *
 * @property array{name: string, label: string, assignable?: bool} $resource
 */
class AdminAccessOptionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return Arr::only($this->resource, ['name', 'label', 'assignable']);
    }
}
