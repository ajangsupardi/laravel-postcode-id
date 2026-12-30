<?php

namespace Ajangsupardi\PostcodeId\Database\Seeders;

use Ajangsupardi\PostcodeId\Services\PostcodeParser;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

class VillageSeeder extends Seeder
{
    /**
     * The full dataset holds 85,595 villages. 1,000-row bulk INSERTs keep
     * the statement count at ±86; callers can pass --workers to seed several
     * chunks in parallel child processes and get per-wave progress output.
     */
    private const CHUNK_SIZE = 1000;

    public function run(): void
    {
        $villageModel = Config::get('postcode.models.village');
        $districtModel = Config::get('postcode.models.district');
        $regencyModel = Config::get('postcode.models.regency');

        if ($villageModel::count() > 0) {
            $this->command?->info('Villages already seeded. Skipping.');

            return;
        }

        $parser = app(PostcodeParser::class);
        $villagesByDistrict = $parser->getVillages();

        $regencyMap = $regencyModel::pluck('id', 'name')->toArray();

        $allDistricts = $districtModel::select('id', 'name', 'regency_id')->get()
            ->keyBy(fn ($d) => $d->regency_id.'|'.$d->name);

        $tableName = app($villageModel)->getTable();

        $this->command?->info('Seeding villages...');

        $triggersDisabled = false;

        if (DB::getDriverName() === 'pgsql') {
            if (self::roleIsSuperuser()) {
                DB::statement('ALTER TABLE '.$tableName.' DISABLE TRIGGER ALL');
                $triggersDisabled = true;
            } else {
                $this->command?->warn(
                    'Database role is not a superuser; skipping DISABLE TRIGGER ALL.'.
                    ' Foreign key checks stay enabled, so seeding will be slower.'
                );
            }
        }

        $workers = (int) env('POSTCODE_SEED_WORKERS', 0);
        $useParallel = $workers > 1 && DB::getDriverName() === 'pgsql';

        try {
            $total = 0;
            $chunkCount = 0;
            $rows = [];
            $now = now();
            $tempFiles = [];

            foreach ($villagesByDistrict as $key => $villageData) {
                $parts = explode('|', $key);
                $regName = $parts[0] ?? '';
                $distName = $parts[1] ?? '';

                $regencyId = $regencyMap[$regName] ?? null;
                if ($regencyId === null) {
                    continue;
                }

                $district = $allDistricts[$regencyId.'|'.$distName] ?? null;
                if ($district === null) {
                    continue;
                }

                foreach ($villageData as $village) {
                    $rows[] = [
                        'district_id' => $district->id,
                        'name' => $village['name'],
                        'postal_code' => $village['postal_code'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                    $total++;

                    if (count($rows) >= self::CHUNK_SIZE) {
                        $chunkCount++;
                        if ($useParallel) {
                            $tempFiles[] = $this->writeChunkFile($villageModel, $rows);
                        } else {
                            $villageModel::insert($rows);
                            $this->command?->info(sprintf('Inserted %d chunks.', $chunkCount));
                        }
                        $rows = [];
                    }
                }
            }

            if ($rows !== []) {
                $chunkCount++;
                if ($useParallel) {
                    $tempFiles[] = $this->writeChunkFile($villageModel, $rows);
                } else {
                    $villageModel::insert($rows);
                    $this->command?->info(sprintf('Inserted %d chunks.', $chunkCount));
                }
            }

            if ($useParallel) {
                $this->insertConcurrently($villageModel, $tempFiles, $workers, $chunkCount);
            }
        } finally {
            if ($triggersDisabled) {
                DB::statement('ALTER TABLE '.$tableName.' ENABLE TRIGGER ALL');
            }
        }

        $this->command?->info('Seeded '.$total.' villages from postcode.');
    }

    /**
     * Insert chunks through worker processes in waves of $workers.
     *
     * @param  list<string>  $tempFiles
     */
    private function insertConcurrently(string $villageModel, array $tempFiles, int $workers, int $totalChunks): void
    {
        $batches = array_chunk($tempFiles, $workers);

        foreach ($batches as $batchIndex => $batch) {
            $tasks = [];

            foreach ($batch as $path) {
                $tasks[] = static fn (): bool => self::insertChunkFromFile($villageModel, $path);
            }

            $results = \Illuminate\Support\Facades\Concurrency::driver('process')->run($tasks, 300);

            foreach ($results as $result) {
                if ($result !== true) {
                    throw new \RuntimeException('A village chunk insert failed.');
                }
            }

            $done = ($batchIndex + 1) * $workers;
            $this->command?->info(sprintf('Inserted %d/%d chunks.', min($done, $totalChunks), $totalChunks));
        }

        array_map('unlink', $tempFiles);
    }

    /**
     * Persist one chunk as JSON and return the file path handed to the child.
     *
     * @param  list<array<string, mixed>>  $chunk
     */
    private function writeChunkFile(string $villageModel, array $chunk): string
    {
        $directory = storage_path('framework/postcode-seed');

        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        $path = $directory.'/'.bin2hex(random_bytes(8)).'.json';
        file_put_contents($path, json_encode(['model' => $villageModel, 'rows' => $chunk]));

        return $path;
    }

    /**
     * Read a chunk file written by the parent and insert it in one statement.
     */
    private static function insertChunkFromFile(string $villageModel, string $path): bool
    {
        $payload = json_decode((string) file_get_contents($path), true);

        if (! is_array($payload) || ($payload['model'] ?? null) !== $villageModel) {
            throw new \RuntimeException("Chunk file is invalid: {$path}");
        }

        /** @var list<array<string, mixed>> $rows */
        $rows = $payload['rows'] ?? [];
        $villageModel::insert($rows);

        return true;
    }

    /**
     * Determine whether the current database role is a PostgreSQL superuser.
     *
     * Disabling or enabling internally generated constraint triggers requires
     * superuser privileges. Managed PostgreSQL roles in production typically
     * are not superusers, so the seeder degrades gracefully for them.
     */
    private static function roleIsSuperuser(): bool
    {
        $row = DB::selectOne('SELECT rolsuper FROM pg_roles WHERE rolname = current_user');

        return $row !== null && $row->rolsuper === 't';
    }
}