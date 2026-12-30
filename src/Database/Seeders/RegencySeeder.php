<?php

namespace Ajangsupardi\PostcodeId\Database\Seeders;

use Ajangsupardi\PostcodeId\Services\PostcodeParser;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Config;

class RegencySeeder extends Seeder
{
    /**
     * The full dataset holds 514 regencies; 1,000-row bulk INSERTs keep the
     * write count low without holding the whole table in one statement.
     */
    private const CHUNK_SIZE = 1000;

    public function run(): void
    {
        $regencyModel = Config::get('postcode.models.regency');
        $provinceModel = Config::get('postcode.models.province');

        if ($regencyModel::count() > 0) {
            $this->command?->info('Regencies already seeded. Skipping.');

            return;
        }

        $parser = app(PostcodeParser::class);
        $regenciesByProvince = $parser->getRegencies();

        $provinceMap = $provinceModel::pluck('id', 'name')->toArray();

        $this->command?->info('Seeding regencies...');

        $rows = [];
        $total = 0;
        $now = now();

        foreach ($regenciesByProvince as $provName => $regencyNames) {
            $provinceId = $provinceMap[$provName] ?? null;
            if ($provinceId === null) continue;

            foreach ($regencyNames as $name) {
                $rows[] = [
                    'province_id' => $provinceId,
                    'name' => $name,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                $total++;

                if (count($rows) >= self::CHUNK_SIZE) {
                    $regencyModel::insert($rows);
                    $rows = [];
                }
            }
        }

        if ($rows !== []) {
            $regencyModel::insert($rows);
        }

        $this->command?->info('Seeded '.$total.' regencies from postcode.');
    }
}