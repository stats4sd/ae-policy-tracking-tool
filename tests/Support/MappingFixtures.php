<?php

namespace Tests\Support;

use App\Enums\ImportStatus;
use App\Models\Assessment;
use App\Models\Import;
use App\Models\ImportCode;
use App\Models\ImportDocument;
use App\Models\User;
use Database\Seeders\DefaultPriorityActionsTableSeeder;
use Database\Seeders\DocumentTypesTableSeeder;
use Database\Seeders\RecommendationsTableSeeder;
use Database\Seeders\ScoresTableSeeder;
use Illuminate\Support\Facades\Artisan;

/** Reference data and staging rows for the mapping tests. */
final class MappingFixtures
{
    /** The five recommendations, the 22 default priority actions with their keywords, the scoring scale and the document types. Run before creating assessments: they copy the default list when created. */
    public static function seedReferenceData(): void
    {
        foreach ([RecommendationsTableSeeder::class, DefaultPriorityActionsTableSeeder::class, ScoresTableSeeder::class, DocumentTypesTableSeeder::class] as $seeder) {
            (new $seeder)->run();
        }

        Artisan::call('app:import-default-search-terms');
    }

    /** An import that is waiting for its mapping, on a new assessment (which has the default priority actions). */
    public static function import(array $attributes = [], ?Assessment $assessment = null): Import
    {
        return Import::factory()->create($attributes + [
            'assessment_id' => ($assessment ?? Assessment::factory()->create())->id,
            'status' => ImportStatus::AwaitingMapping,
        ]);
    }

    /** A staged code. Quotations are only counted, not created. */
    public static function code(Import $import, string $name, array $attributes = [], array $groups = []): ImportCode
    {
        return ImportCode::factory()->create($attributes + [
            'import_id' => $import->id,
            'name' => $name,
            'group_names' => $groups,
            'quotation_count' => 3,
        ]);
    }

    public static function document(Import $import, string $name, array $groups = [], array $attributes = []): ImportDocument
    {
        return ImportDocument::factory()->create($attributes + ['import_id' => $import->id, 'name' => $name, 'group_names' => $groups]);
    }

    public static function platformAdmin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('admin');

        return $user;
    }

    public static function assessmentAdmin(Assessment $assessment): User
    {
        $user = User::factory()->create();
        $assessment->members()->attach($user->id, ['is_admin' => true]);

        return $user;
    }
}
