<?php

namespace Ajangsupardi\PostcodeId\Database\Seeders;

use Ajangsupardi\PostcodeId\Services\PostcodeParser;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Config;

class DistrictSeeder extends Seeder
{
    /**
     * The full dataset holds 7,277 districts; one updateOrCreate per row
     * meant ±7,300 round-trips, which is most of the seed wall time. Bulk
     * 1,000-row INSERTs bring that to a handful of statements.
     */
    private const CHUNK_SIZE = 1000;

    public function run(): void
    {
        $districtModel = Config::get('postcode.models.district');
        $regencyModel = Config::get('postcode.models.regency');

        if ($districtModel::count() > 0) {
            $this->command?->info('Districts already seeded. Skipping.');

            return;
        }

        $parser = app(PostcodeParser::class);
        $districtsByRegency = $parser->getDistricts();

        $regencyMap = $regencyModel::pluck('id', 'name')->toArray();

        $this->command?->info('Seeding districts...');

        $rows = [];
        $total = 0;
        $now = now();

        foreach ($districtsByRegency as $regName => $districtNames) {
            $regencyId = $regencyMap[$regName] ?? null;
            if ($regencyId === null) continue;

            foreach ($districtNames as $name) {
                $rows[] = [
                    'regency_id' => $regencyId,
                    'name' => $name,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                $total++;

                if (count($rows) >= self::CHUNK_SIZE) {
                    $districtModel::insert($rows);
                    $rows = [];
                }
            }
        }

        if ($rows !== []) {
            $districtModel::insert($rows);
        }

        $this->command?->info('Seeded '.$total.' districts from postcode.');
    }
}