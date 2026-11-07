<?php

namespace App\Models;

use App\Enums\ConsentType;
use Database\Factories\ConsentTextFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['consent_type', 'version', 'title', 'body', 'is_active', 'published_by_user_id', 'published_at'])]
class ConsentText extends Model
{
    /** @use HasFactory<ConsentTextFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'consent_type' => ConsentType::class,
            'version' => 'integer',
            'is_active' => 'boolean',
            'published_at' => 'datetime',
        ];
    }
}
