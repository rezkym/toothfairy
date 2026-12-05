<?php

namespace App\Enums;

enum ToothSurface: string
{
    case Mesial = 'mesial';
    case Distal = 'distal';
    case Occlusal = 'occlusal';
    case Buccal = 'buccal';
    case Lingual = 'lingual';

    public function label(): string
    {
        return match ($this) {
            self::Mesial => 'Mesial',
            self::Distal => 'Distal',
            self::Occlusal => 'Oklusal/Insisal',
            self::Buccal => 'Bukal/Labial',
            self::Lingual => 'Lingual/Palatal',
        };
    }
}
