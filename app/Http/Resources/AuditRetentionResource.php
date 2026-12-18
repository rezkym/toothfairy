<?php

namespace App\Http\Resources;

use App\Support\Audit\AuditRetention;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Satu baris masa simpan di Pengaturan sistem [D-604, D-826]: whitelist `log_name`, `label`, `locked`, `retention`, dan `estimates`
 * (hanya baris yang dapat diatur).
 *
 * @property array{log_name: string, locked: bool, retention: int|string, estimates?: array<int, int>} $resource
 */
class AuditRetentionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'log_name' => $this->resource['log_name'],
            'label' => AuditRetention::rowLabel($this->resource['log_name']),
            'locked' => $this->resource['locked'],
            'retention' => $this->resource['retention'],
            // Objek, bukan array: resource Laravel menomori ulang array berkunci angka, dan `{}` (bukan `[]`) tetap untuk peta kosong.
            ...(isset($this->resource['estimates']) ? ['estimates' => (object) $this->resource['estimates']] : []),
        ];
    }
}
