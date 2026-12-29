<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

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
        $this->call(AePrincipleRecommendationTableSeeder::class);
        $this->call(DefaultPriorityActionsTableSeeder::class);
        $this->call(ScoresTableSeeder::class);
        $this->call(DocumentTypesTableSeeder::class);
        $this->call(DefaultSearchTermsSeeder::class);
        $this->call(LanguagesTableSeeder::class);

        if (app()->isLocal()) {
            $this->call(TestSeeder::class);
        }
    }
}
