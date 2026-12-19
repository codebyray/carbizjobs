<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class JobBoardSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            JobTaxonomySeeder::class,
            LocationSeeder::class,
        ]);
    }
}
