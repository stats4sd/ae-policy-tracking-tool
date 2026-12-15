<?php

namespace App\Imports\Mapping;

use App\Models\Assessment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A copy of an assessment's priority actions and keywords, taken when the mapping of an import is confirmed (spec
 * 6.3 and 6.6). Rolling the import back restores the assessment from it. The rows are stored exactly as they are in
 * the database (every stored column, including `id`), so they can be put back with their original ids.
 */
class PrioritySnapshot
{
    /** @return array{taken_at: string, priority_actions: list<array<string, mixed>>, search_terms: list<array<string, mixed>>} */
    public function take(Assessment $assessment): array
    {
        return [
            'taken_at' => now()->toIso8601String(),
            'priority_actions' => $this->rows('priority_actions', $assessment),
            'search_terms' => $this->rows('search_terms', $assessment),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function rows(string $table, Assessment $assessment): array
    {
        // Generated columns (`code_and_short_name`) are computed by the database and cannot be written back.
        $columns = collect(Schema::getColumns($table))->filter(fn (array $c) => empty($c['generation']))->pluck('name')->all();

        return DB::table($table)->where('assessment_id', $assessment->id)->orderBy('id')->get($columns)
            ->map(fn (object $row): array => (array) $row)->all();
    }
}
