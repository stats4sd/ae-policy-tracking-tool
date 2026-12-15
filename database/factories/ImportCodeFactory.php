<?php

namespace Database\Factories;

use App\Models\Import;
use App\Models\ImportCode;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ImportCode> */
class ImportCodeFactory extends Factory
{
    protected $model = ImportCode::class;

    public function definition(): array
    {
        return [
            'import_id' => Import::factory(),
            'source_guid' => strtoupper(fake()->unique()->uuid()),
            'name' => fake()->unique()->words(3, true),
            'group_names' => [],
        ];
    }
}
