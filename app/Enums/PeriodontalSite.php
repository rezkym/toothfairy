<?php

namespace App\Enums;

enum PeriodontalSite: string
{
    case DistoBuccal = 'disto_buccal';
    case MidBuccal = 'mid_buccal';
    case MesioBuccal = 'mesio_buccal';
    case DistoLingual = 'disto_lingual';
    case MidLingual = 'mid_lingual';
    case MesioLingual = 'mesio_lingual';

    public function label(bool $upperJaw): string
    {
        $inner = $upperJaw ? 'palatal' : 'lingual';

        return match ($this) {
            self::DistoBuccal => 'Distobukal',
            self::MidBuccal => 'Bukal',
            self::MesioBuccal => 'Mesiobukal',
            self::DistoLingual => 'Disto'.$inner,
            self::MidLingual => ucfirst($inner),
            self::MesioLingual => 'Mesio'.$inner,
        };
    }
}
