<?php

namespace App\Enums;

use App\Support\FdiTooth;

enum AdditionalToothSurface: string
{
    case Root = 'root';
    case CervicalBuccal = 'cervical_buccal';
    case CervicalLingual = 'cervical_lingual';
    case ClassFourMesial = 'class_four_mesial';
    case ClassFourDistal = 'class_four_distal';

    public function label(): string
    {
        return match ($this) {
            self::Root => 'Akar',
            self::CervicalBuccal => 'Servikal bukal/labial',
            self::CervicalLingual => 'Servikal lingual/palatal',
            self::ClassFourMesial => 'Kelas 4 mesial',
            self::ClassFourDistal => 'Kelas 4 distal',
        };
    }

    public function isAnteriorOnly(): bool
    {
        return $this === self::ClassFourMesial || $this === self::ClassFourDistal;
    }

    public function appliesTo(int $toothNumber): bool
    {
        return ! $this->isAnteriorOnly() || FdiTooth::isAnterior($toothNumber);
    }
}
