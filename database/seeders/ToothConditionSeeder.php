<?php

namespace Database\Seeders;

use App\Models\ToothCondition;
use Illuminate\Database\Seeder;

class ToothConditionSeeder extends Seeder
{
    public function run(): void
    {
        $conditions = [
            'healthy' => 'Sehat/normal',
            'caries' => 'Karies (berlubang)',
            'filling' => 'Tambalan',
            'temporary_filling' => 'Tambalan sementara',
            'root_remnant' => 'Sisa akar',
            'missing' => 'Gigi hilang',
            'extracted' => 'Dicabut (pada kunjungan ini)',
            'crown' => 'Mahkota/crown',
            'bridge' => 'Jembatan/bridge',
            'root_canal_treatment' => 'Perawatan saluran akar',
            'denture' => 'Gigi tiruan',
            'implant' => 'Implan',
            'unerupted_impacted' => 'Belum erupsi/impaksi',
            'mobile' => 'Goyang',
            'fracture' => 'Fraktur',
        ];

        foreach (array_keys($conditions) as $sortOrder => $code) {
            ToothCondition::query()->firstOrCreate(['code' => $code], [
                'label' => $conditions[$code],
                'symbol' => null,
                'color' => null,
                'sort_order' => $sortOrder,
                'is_active' => true,
            ]);
        }
    }
}
