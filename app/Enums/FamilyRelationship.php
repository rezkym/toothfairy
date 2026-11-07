<?php

namespace App\Enums;

enum FamilyRelationship: string
{
    case Self = 'self';
    case Child = 'child';
    case Spouse = 'spouse';
    case Parent = 'parent';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Self => 'Diri sendiri',
            self::Child => 'Anak',
            self::Spouse => 'Pasangan',
            self::Parent => 'Orang tua',
            self::Other => 'Lainnya',
        };
    }
}
