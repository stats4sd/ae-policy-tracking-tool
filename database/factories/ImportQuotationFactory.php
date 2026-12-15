<?php

namespace Database\Factories;

use App\Models\ImportDocument;
use App\Models\ImportQuotation;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ImportQuotation> */
class ImportQuotationFactory extends Factory
{
    protected $model = ImportQuotation::class;

    public function definition(): array
    {
        return [
            'import_document_id' => ImportDocument::factory(),
            'import_id' => fn (array $attrs) => ImportDocument::find($attrs['import_document_id'])->import_id,
            'source_ref' => '1:'.fake()->unique()->numberBetween(1, 1000000),
            'source_guid' => strtoupper(fake()->unique()->uuid()),
            'start_page' => 1,
            'end_page' => 1,
            'start_index' => 1,
            'end_index' => 10,
            'text' => fake()->sentence(),
        ];
    }
}
