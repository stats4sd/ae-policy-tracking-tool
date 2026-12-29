<?php

use App\Exports\AssessmentDataExport\AssessmentExport;
use App\Exports\DocumentSummaryExport\DocumentSummaryExport;
use App\Exports\ExtractByRecommendationExport;
use App\Models\Assessment;
use App\Models\Extract;
use App\Models\PolicyDocument;
use App\Models\PriorityAction;
use App\Models\Recommendation;
use App\Models\Score;
use App\Models\Statement;
use App\Models\Theme;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/*
 * Every sheet must put each value under its own heading. A sheet with a different number of headings and values has
 * its columns shifted, which is easy to miss in a spreadsheet.
 */
it('has as many values as headings on every sheet of every export', function (string $export) {
    Recommendation::factory()->create(['id' => 1]);
    Score::factory()->count(2)->create();

    $assessment = Assessment::factory()->create();
    $document = PolicyDocument::factory()->create(['assessment_id' => $assessment->id]);
    $priorityAction = PriorityAction::factory()->create(['assessment_id' => $assessment->id, 'code' => '1.1']);
    $theme = Theme::factory()->create(['assessment_id' => $assessment->id, 'priority_action_id' => $priorityAction->id]);
    $extract = Extract::factory()->create(['policy_document_id' => $document->id, 'theme_id' => $theme->id]);
    $extract->priorityActions()->attach($priorityAction->id, ['score_id' => Score::first()->id]);
    $statement = Statement::factory()->create(['assessment_id' => $assessment->id, 'priority_action_id' => $priorityAction->id, 'theme_id' => $theme->id]);
    $statement->extracts()->attach($extract->id);

    $sheets = (new $export($assessment))->sheets();
    $checked = 0;

    foreach ($sheets as $sheet) {
        $sheets = $sheet instanceof WithMultipleSheets ? $sheet->sheets() : [$sheet];

        foreach ($sheets as $single) {
            if (! $single instanceof FromCollection || ! $single instanceof WithHeadings) {
                continue;
            }

            $expected = count($single->headings());

            foreach ($single->collection()->take(3) as $row) {
                $values = $single instanceof WithMapping ? $single->map($row) : array_values((array) $row);

                expect($values)->toHaveCount($expected, class_basename($single).' has '.$expected.' headings but '.count($values).' values');
                $checked++;
            }
        }
    }

    expect($checked)->toBeGreaterThan(0);
})->with([
    'assessment data' => AssessmentExport::class,
    'document summary' => DocumentSummaryExport::class,
    'extracts by recommendation' => ExtractByRecommendationExport::class,
]);
