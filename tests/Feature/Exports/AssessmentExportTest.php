<?php

use App\Exports\AssessmentDataExport\AssessmentExport;
use App\Exports\AssessmentDataExport\AssessmentSummaryExport;
use App\Exports\AssessmentDataExport\ExtractExport;
use App\Exports\AssessmentDataExport\PolicyDocumentExport;
use App\Exports\AssessmentDataExport\PriorityActionExport;
use App\Exports\AssessmentDataExport\StatementExport;
use App\Exports\AssessmentDataExport\ThemeExport;
use App\Models\Assessment;
use App\Models\Extract;
use App\Models\PolicyDocument;
use App\Models\PriorityAction;
use App\Models\Recommendation;
use App\Models\Statement;

describe('AssessmentExport', function () {

    it('has a sheet for the summary, documents, extracts, themes, statements and priority actions', function () {
        $assessment = Assessment::factory()->create();
        $export = new AssessmentExport($assessment);

        expect($export->sheets())->toHaveCount(6)
            ->and(array_map('get_class', $export->sheets()))->toBe([
                AssessmentSummaryExport::class,
                PolicyDocumentExport::class,
                ExtractExport::class,
                ThemeExport::class,
                StatementExport::class,
                PriorityActionExport::class,
            ]);
    });

});

describe('ExtractExport', function () {

    it('exports extracts for the assessment', function () {
        $assessment = Assessment::factory()->create();
        $document = PolicyDocument::factory()->create(['assessment_id' => $assessment->id]);
        Extract::factory()->count(3)->create(['policy_document_id' => $document->id]);

        $export = new ExtractExport($assessment);

        expect($export->collection())->toHaveCount(3);
    });

    it('has correct headings', function () {
        $assessment = Assessment::factory()->create();
        $export = new ExtractExport($assessment);
        $headings = $export->headings();

        expect($headings)->toContain('Extract')
            ->and($headings)->toContain('Policy Document');
    });

    it('has title Document Extracts', function () {
        $assessment = Assessment::factory()->create();
        $export = new ExtractExport($assessment);

        expect($export->title())->toBe('Document Extracts');
    });

});

describe('PolicyDocumentExport', function () {

    it('exports policy documents for the assessment', function () {
        $assessment = Assessment::factory()->create();
        PolicyDocument::factory()->count(2)->create(['assessment_id' => $assessment->id]);

        $export = new PolicyDocumentExport($assessment);

        expect($export->collection())->toHaveCount(2);
    });

    it('counts each statement that uses the document once, however many of its extracts the statement uses', function () {
        $assessment = Assessment::factory()->create();
        $priorityAction = PriorityAction::factory()->create(['assessment_id' => $assessment->id]);
        $document = PolicyDocument::factory()->create(['assessment_id' => $assessment->id]);
        $otherDocument = PolicyDocument::factory()->create(['assessment_id' => $assessment->id]);

        $extracts = Extract::factory()->count(2)->create(['policy_document_id' => $document->id]);
        $otherExtract = Extract::factory()->create(['policy_document_id' => $otherDocument->id]);

        $statements = Statement::factory()->count(3)->create([
            'assessment_id' => $assessment->id,
            'priority_action_id' => $priorityAction->id,
        ]);
        $statements[0]->extracts()->attach($extracts->pluck('id'));
        $statements[1]->extracts()->attach($extracts[0]->id);
        $statements[2]->extracts()->attach($otherExtract->id);

        $export = new PolicyDocumentExport($assessment);
        $headings = $export->headings();

        expect(array_combine($headings, $export->map($document))['# Statements'])->toBe(2)
            ->and(array_combine($headings, $export->map($otherDocument))['# Statements'])->toBe(1);
    });

});

describe('StatementExport', function () {

    it('exports statements for the assessment', function () {
        $assessment = Assessment::factory()->create();
        $recommendation = Recommendation::factory()->create();
        $priorityAction = PriorityAction::factory()->create(['recommendation_id' => $recommendation->id]);
        Statement::factory()->count(4)->create([
            'assessment_id' => $assessment->id,
            'priority_action_id' => $priorityAction->id,
        ]);

        $export = new StatementExport($assessment);

        expect($export->collection()->count())->toBe(4);
    });

    it('has a value under each heading', function () {
        Recommendation::factory()->create(['id' => 1]);
        $assessment = Assessment::factory()->create(['title' => 'Test assessment']);
        $priorityAction = PriorityAction::factory()->create(['assessment_id' => $assessment->id, 'code' => '1.1']);
        $statement = Statement::factory()->create([
            'assessment_id' => $assessment->id,
            'priority_action_id' => $priorityAction->id,
            'name' => 'The statement',
        ]);

        $export = new StatementExport($assessment);
        $row = $export->map($export->collection()->first());

        expect($row)->toHaveCount(count($export->headings()))
            ->and(array_combine($export->headings(), $row))->toMatchArray([
                'Assessment' => 'Test assessment',
                'Priority Action' => '1.1',
                'Statement Text' => 'The statement',
                '# Supporting Extracts' => 0,
            ]);
    });

});

describe('AssessmentSummaryExport', function () {

    it('shows the date the assessment was finalised', function () {
        $assessment = Assessment::factory()->create(['finalised_at' => '2026-03-04 10:00:00']);

        $row = (new AssessmentSummaryExport($assessment))->collection()->first();

        expect((string) $row['Finalized At'])->toContain('2026-03-04');
    });

    it('leaves the date empty for an assessment that is not finalised', function () {
        $assessment = Assessment::factory()->create(['finalised_at' => null]);

        expect((new AssessmentSummaryExport($assessment))->collection()->first()['Finalized At'])->toBeNull();
    });
});
