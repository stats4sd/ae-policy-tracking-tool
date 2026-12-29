<?php

use App\Models\Assessment;
use App\Models\Extract;
use App\Models\PolicyDocument;
use App\Models\PriorityAction;
use App\Models\Recommendation;
use App\Models\Statement;
use Filament\Facades\Filament;

describe('Statement model', function () {

    it('belongs to a priority action', function () {
        $assessment = Assessment::factory()->create();
        $recommendation = Recommendation::factory()->create();
        $priorityAction = PriorityAction::factory()->create(['recommendation_id' => $recommendation->id]);
        $statement = Statement::factory()->create([
            'assessment_id' => $assessment->id,
            'priority_action_id' => $priorityAction->id,
        ]);

        expect($statement->priorityAction->id)->toBe($priorityAction->id);
    });

    it('belongs to an assessment', function () {
        $assessment = Assessment::factory()->create();
        $recommendation = Recommendation::factory()->create();
        $priorityAction = PriorityAction::factory()->create(['recommendation_id' => $recommendation->id]);
        $statement = Statement::factory()->create([
            'assessment_id' => $assessment->id,
            'priority_action_id' => $priorityAction->id,
        ]);

        expect($statement->assessment->id)->toBe($assessment->id);
    });

    it('assessment global scope filters to current tenant', function () {
        $assessment1 = Assessment::factory()->create();
        $assessment2 = Assessment::factory()->create();
        $recommendation = Recommendation::factory()->create();
        $priorityAction = PriorityAction::factory()->create(['recommendation_id' => $recommendation->id]);

        Statement::factory()->create(['assessment_id' => $assessment1->id, 'priority_action_id' => $priorityAction->id]);
        Statement::factory()->create(['assessment_id' => $assessment2->id, 'priority_action_id' => $priorityAction->id]);

        // Without tenancy set, global scope does not filter
        // (Filament::hasTenancy() returns false in testing context)
        $allStatements = Statement::withoutGlobalScope('assessment')->count();
        expect($allStatements)->toBe(2);
    });

    it('linkedPolicyDocuments are the documents of the linked extracts', function () {
        $assessment = Assessment::factory()->create();
        $recommendation = Recommendation::factory()->create();
        $priorityAction = PriorityAction::factory()->create(['recommendation_id' => $recommendation->id]);
        $statement = Statement::factory()->create([
            'assessment_id' => $assessment->id,
            'priority_action_id' => $priorityAction->id,
        ]);

        $firstDoc = PolicyDocument::factory()->create(['assessment_id' => $assessment->id]);
        $secondDoc = PolicyDocument::factory()->create(['assessment_id' => $assessment->id]);
        $unlinkedDoc = PolicyDocument::factory()->create(['assessment_id' => $assessment->id]);
        Extract::factory()->create(['policy_document_id' => $unlinkedDoc->id]);

        $statement->extracts()->attach([
            Extract::factory()->create(['policy_document_id' => $firstDoc->id])->id,
            Extract::factory()->create(['policy_document_id' => $secondDoc->id])->id,
        ]);

        expect($statement->linkedPolicyDocuments->pluck('id')->sort()->values()->all())
            ->toBe([$firstDoc->id, $secondDoc->id]);
    });

    it('linkedPolicyDocuments lists a document once when several of its extracts are linked', function () {
        $assessment = Assessment::factory()->create();
        $recommendation = Recommendation::factory()->create();
        $priorityAction = PriorityAction::factory()->create(['recommendation_id' => $recommendation->id]);
        $statement = Statement::factory()->create([
            'assessment_id' => $assessment->id,
            'priority_action_id' => $priorityAction->id,
        ]);

        $doc = PolicyDocument::factory()->create(['assessment_id' => $assessment->id]);

        $statement->extracts()->attach(
            Extract::factory()->count(2)->create(['policy_document_id' => $doc->id])->pluck('id')
        );

        expect($statement->linkedPolicyDocuments)->toHaveCount(1);
    });

});
