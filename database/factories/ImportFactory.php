<?php

namespace Database\Factories;

use App\Enums\ImportStatus;
use App\Models\Assessment;
use App\Models\Import;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Import> */
class ImportFactory extends Factory
{
    protected $model = Import::class;

    public function definition(): array
    {
        return [
            'assessment_id' => Assessment::factory(),
            'status' => ImportStatus::Uploaded,
            'source_format' => 'atlasti',
            'original_filename' => 'project.atlasti',
            'stored_path' => '/tmp/project.atlasti',
            'source_project_id' => strtoupper(fake()->uuid()),
            'content_hash' => hash('sha256', fake()->unique()->uuid()),
            'source_version' => '26.0.102',
        ];
    }
}
