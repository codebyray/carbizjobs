<?php

namespace Database\Seeders;

use App\Support\JobReferenceData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use SplFileObject;

class LocationSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            // Bulk upserts do not dispatch model events.
            DB::afterCommit(JobReferenceData::forgetFilters(...));
            DB::afterCommit(JobReferenceData::forgetAliases(...));
            $this->import('states', ['code', 'name']);
            $this->import('zip_codes', ['code', 'state_code', 'city', 'aliases', 'latitude', 'longitude']);
        });
    }

    private function import(string $table, array $columns): void
    {
        $file = new SplFileObject(database_path("seeders/data/{$table}.csv"));
        $file->setCsvControl(',', '"', '');
        if ($file->fgetcsv() !== $columns) {
            throw new RuntimeException("Unexpected columns in {$table}.csv");
        }

        $batch = [];
        $updates = array_slice($columns, 1);
        while (! $file->eof()) {
            $values = $file->fgetcsv();
            if ($values === false || $values === [null]) {
                continue;
            }
            $row = array_combine($columns, $values);
            if ($table === 'zip_codes') {
                if (! preg_match('/^[0-9]{5}$/', $row['code'])) {
                    throw new RuntimeException('Invalid ZIP code at row '.$file->key());
                }
                if ($row['latitude'] === '' && $row['longitude'] === '') {
                    $row['latitude'] = $row['longitude'] = null;
                }
            }
            $batch[] = $row;
            // Keep each statement below SQLite's older 999-parameter limit.
            if (count($batch) === 150) {
                DB::table($table)->upsert($batch, ['code'], $updates);
                $batch = [];
            }
        }

        if ($batch) {
            DB::table($table)->upsert($batch, ['code'], $updates);
        }
    }
}
