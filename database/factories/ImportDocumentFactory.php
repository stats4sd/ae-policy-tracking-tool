<?php

namespace Database\Factories;

use App\Models\Import;
use App\Models\ImportDocument;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ImportDocument> */
class ImportDocumentFactory extends Factory
{
    protected $model = ImportDocument::class;

    public function definition(): array
    {
        return [
            'import_id' => Import::factory(),
            'source_ref' => (string) fake()->unique()->numberBetween(1, 1000000),
            'source_guid' => strtoupper(fake()->unique()->uuid()),
            'name' => fake()->words(3, true),
            'content_hash' => hash('sha256', fake()->unique()->uuid()),
            'group_names' => [],
            'page_count' => 3,
        ];
    }
}
