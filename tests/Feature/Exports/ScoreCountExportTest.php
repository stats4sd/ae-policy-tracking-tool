<?php

use App\Exports\DocumentSummaryExport\AllRecommendationsExport;
use App\Exports\DocumentSummaryExport\RecommendationExport;
use App\Exports\ExtractByRecommendationSheet;
use App\Models\Assessment;
use App\Models\Extract;
use App\Models\PolicyDocument;
use App\Models\PriorityAction;
use App\Models\Recommendation;
use App\Models\Score;

beforeEach(function () {
    $this->assessment = Assessment::factory()->create();
    $this->document = PolicyDocument::factory()->create(['assessment_id' => $this->assessment->id]);
    $this->recommendation = Recommendation::factory()->create();
    [$this->first, $this->second] = PriorityAction::factory()->count(2)->create([
        'assessment_id' => $this->assessment->id,
        'recommendation_id' => $this->recommendation->id,
    ]);
    $this->high = Score::factory()->create(['name' => 'High', 'score' => 4]);
    $this->low = Score::factory()->create(['name' => 'Low', 'score' => -2]);

    // one extract, two priority actions, two different scores
    $extract = Extract::factory()->create(['policy_document_id' => $this->document->id]);
    $extract->syncPriorityActions([
        ['priority_action_id' => $this->first->id, 'score_id' => $this->high->id],
        ['priority_action_id' => $this->second->id, 'score_id' => $this->low->id],
    ]);
});

it('counts an extract under the score of each priority action', function () {
    $rows = (new RecommendationExport($this->assessment, $this->recommendation))->collection();

    $count = fn (PriorityAction $action, Score $score) => $rows
        ->first(fn ($row) => $row['priority_action']->id === $action->id && $row['score_description'] === $score->name)['total'];

    expect($count($this->first, $this->high))->toBe(1)
        ->and($count($this->first, $this->low))->toBe(0)
        ->and($count($this->second, $this->low))->toBe(1)
        ->and($count($this->second, $this->high))->toBe(0);
});

it('counts an extract under each score at recommendation level', function () {
    $rows = (new AllRecommendationsExport($this->assessment))->collection()
        ->where('recommendation', $this->recommendation->fresh()->code_and_short_title);

    expect($rows->firstWhere('score_description', 'High')['total'])->toBe(1)
        ->and($rows->firstWhere('score_description', 'Low')['total'])->toBe(1);
});

it('lists the score of the priority action on each extract row', function () {
    $rows = (new ExtractByRecommendationSheet($this->assessment, $this->recommendation))->collection();

    $scoreFor = fn (PriorityAction $action) => $rows->first(fn ($row) => $row['priority_action']->id === $action->id)['score']->name;

    expect($scoreFor($this->first))->toBe('High')
        ->and($scoreFor($this->second))->toBe('Low');
});
