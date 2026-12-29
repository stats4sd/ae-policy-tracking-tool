<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(RolesTableSeeder::class);
        $this->call(AePrinciplesTableSeeder::class);
        $this->call(RecommendationsTableSeeder::class);
        $this->call(DefaultPriorityActionsTableSeeder::class);
        $this->call(ScoresTableSeeder::class);
        $this->call(DocumentTypesTableSeeder::class);
        $this->importDefaultSearchTerms();
        $this->call(LanguagesTableSeeder::class);

        if (app()->isLocal()) {
            $this->call(TestSeeder::class);
        }
    }

    /**
     * The default search terms come from database/data/search_terms_combined.csv, through the same command that
     * updates them later.
     */
    private function importDefaultSearchTerms(): void
    {
        $exitCode = Artisan::call('app:import-default-search-terms', [], $this->command?->getOutput());

        if ($exitCode !== 0) {
            throw new RuntimeException('The default search terms could not be imported.');
        }
    }
}
