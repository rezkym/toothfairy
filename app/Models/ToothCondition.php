<?php

namespace App\Models;

use Database\Factories\ToothConditionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['code', 'label', 'symbol', 'color', 'sort_order', 'is_active'])]
class ToothCondition extends Model
{
    /** @use HasFactory<ToothConditionFactory> */
    use HasFactory;

    /** @return array{sort_order: 'integer', is_active: 'boolean'} */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
