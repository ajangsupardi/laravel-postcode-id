<?php

namespace Ajangsupardi\PostcodeId\Database\Seeders;

use Ajangsupardi\PostcodeId\Services\PostcodeParser;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Config;

class ProvinceSeeder extends Seeder
{
    /**
     * The full dataset holds 38 provinces; one bulk INSERT is the simplest
     * fast path and keeps the idempotency contract of "already seeded → skip".
     */
    private const ROWS = 38;

    public function run(): void
    {
        $model = Config::get('postcode.models.province');

        if ($model::count() > 0) {
            $this->command?->info('Provinces already seeded. Skipping.');

            return;
        }

        $parser = app(PostcodeParser::class);
        $provinces = $parser->getProvinces();

        $isoMap = [
            'Aceh' => 'AC', 'Bali' => 'BA', 'Banten' => 'BT', 'Sumatera Utara' => 'SU',
            'Sumatera Barat' => 'SB', 'Riau' => 'RI', 'Jambi' => 'JA', 'Sumatera Selatan' => 'SS',
            'Bengkulu' => 'BE', 'Lampung' => 'LA', 'Kepulauan Bangka Belitung' => 'BB',
            'Kepulauan Riau' => 'KR', 'DKI Jakarta' => 'JK', 'Jawa Barat' => 'JB',
            'Jawa Tengah' => 'JT', 'DI Yogyakarta' => 'YO', 'Jawa Timur' => 'JI',
            'Nusa Tenggara Barat' => 'NB', 'Nusa Tenggara Timur' => 'NT',
            'Kalimantan Barat' => 'KB', 'Kalimantan Tengah' => 'KT', 'Kalimantan Selatan' => 'KS',
            'Kalimantan Timur' => 'KI', 'Kalimantan Utara' => 'KU', 'Sulawesi Utara' => 'SA',
            'Sulawesi Tengah' => 'ST', 'Sulawesi Selatan' => 'SN', 'Sulawesi Tenggara' => 'SG',
            'Gorontalo' => 'GO', 'Sulawesi Barat' => 'SR', 'Maluku' => 'MA', 'Maluku Utara' => 'MU',
            'Papua Barat' => 'PB', 'Papua' => 'PA', 'Papua Selatan' => 'PS', 'Papua Tengah' => 'PT',
            'Papua Pegunungan' => 'PP', 'Papua Barat Daya' => 'PD',
        ];

        $this->command?->info('Seeding provinces...');

        $rows = array_map(
            fn (string $name): array => [
                'code' => $isoMap[$name] ?? strtoupper(substr($name, 0, 2)),
                'name' => $name,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            $provinces,
        );

        $model::insert($rows);

        $this->command?->info('Seeded '.count($rows).' provinces from postcode.');
    }
}
