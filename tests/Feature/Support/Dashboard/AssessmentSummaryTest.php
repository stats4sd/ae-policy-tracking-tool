<?php

use App\Enums\OpeningType;
use App\Models\Assessment;
use App\Models\Extract;
use App\Models\PolicyDocument;
use App\Support\Dashboard\AssessmentSummary;
use App\Support\Dashboard\EntryPointFinder;
use Tests\Support\ScoredEvidence;

beforeEach(function () {
    ScoredEvidence::scale();

    $this->assessment = Assessment::factory()->create(['year' => 2026]);
    $this->document = PolicyDocument::factory()->create(['assessment_id' => $this->assessment->id]);
});

describe('scores', function () {
    it('scores a recommendation from the quotations of all its priority actions', function () {
        ScoredEvidence::quotations($this->document, ScoredEvidence::priorityAction($this->assessment, '3.1'), [2, 3]);
        ScoredEvidence::quotations($this->document, ScoredEvidence::priorityAction($this->assessment, '3.2'), [5, -2, 'constraint']);

        $summary = AssessmentSummary::for($this->assessment);
        $recommendation = $summary->recommendations()[3];

        expect($summary->profileOf($recommendation)->score())->toBe(2)
            ->and($summary->profileOf($recommendation)->constraints)->toBe(1)
            ->and($summary->priorityActions($recommendation))->toHaveCount(2)
            ->and($summary->priorityActionsWithEvidence($recommendation))->toHaveCount(2);
    });

    it('gives the index as the mean of the five recommendation scores, counting those without evidence as 0', function () {
        ScoredEvidence::quotations($this->document, ScoredEvidence::priorityAction($this->assessment, '1.1'), [4]);
        ScoredEvidence::quotations($this->document, ScoredEvidence::priorityAction($this->assessment, '2.1'), [-1]);

        expect(AssessmentSummary::for($this->assessment)->index())->toBe(0.6);
    });

    it('has no index when nothing is scored', function () {
        ScoredEvidence::quotations($this->document, ScoredEvidence::priorityAction($this->assessment, '1.1'), [null, 'constraint']);

        expect(AssessmentSummary::for($this->assessment)->index())->toBeNull();
    });

    it('counts only verified quotations of its own assessment', function () {
        $action = ScoredEvidence::priorityAction($this->assessment, '1.1');
        ScoredEvidence::quotations($this->document, $action, [3]);

        $automatic = Extract::factory()->automatic()->create(['policy_document_id' => $this->document->id]);
        $automatic->priorityActions()->attach($action->id, ['score_id' => null]);

        [$deleted] = ScoredEvidence::quotations($this->document, $action, [-4]);
        $deleted->delete();

        $other = Assessment::factory()->create();
        ScoredEvidence::quotations(
            PolicyDocument::factory()->create(['assessment_id' => $other->id]),
            ScoredEvidence::priorityAction($other, '1.1'),
            [-4],
        );

        $profile = AssessmentSummary::for($this->assessment)->overall();

        expect($profile->total())->toBe(1)
            ->and($profile->score())->toBe(3);
    });

    it('counts a quotation once in a recommendation when it is linked to two of its priority actions', function () {
        $first = ScoredEvidence::priorityAction($this->assessment, '1.1');
        $second = ScoredEvidence::priorityAction($this->assessment, '1.2');
        [$extract] = ScoredEvidence::quotations($this->document, $first, [2]);
        $extract->priorityActions()->attach($second->id, ['score_id' => $extract->priorityActions()->first()->pivot->score_id]);

        $summary = AssessmentSummary::for($this->assessment);

        expect($summary->profileOf($summary->recommendations()[1])->total())->toBe(1)
            ->and($summary->profileOf($first)->total())->toBe(1)
            ->and($summary->profileOf($second)->total())->toBe(1);
    });

    it('scores each document by recommendation from its own quotations', function () {
        $action = ScoredEvidence::priorityAction($this->assessment, '4.1');
        $second = PolicyDocument::factory()->create(['assessment_id' => $this->assessment->id]);
        ScoredEvidence::quotations($this->document, $action, [4]);
        ScoredEvidence::quotations($second, $action, [1, -3]);

        $summary = AssessmentSummary::for($this->assessment);
        $recommendation = $summary->recommendations()[4];

        expect($summary->profileOf($this->document, $recommendation)->score())->toBe(4)
            ->and($summary->profileOf($second, $recommendation)->score())->toBe(-2);
    });

    it('lists the quotations behind a score, most regressive first', function () {
        $action = ScoredEvidence::priorityAction($this->assessment, '3.1');
        ScoredEvidence::quotations($this->document, $action, [-1, -4, 2]);

        $quotations = AssessmentSummary::for($this->assessment)->quotations($action, OpeningType::PerverseIncentive);

        expect($quotations->map(fn (Extract $quotation) => $quotation->score->scalePlace())->all())->toBe([-4, -1]);
    });
});

describe('entry points', function () {
    it('finds perverse incentives, commitments, constraints, exemplary provisions and gaps', function () {
        $regressive = ScoredEvidence::priorityAction($this->assessment, '3.1');
        $commitments = ScoredEvidence::priorityAction($this->assessment, '3.2');
        $strong = ScoredEvidence::priorityAction($this->assessment, '4.1');
        $silent = ScoredEvidence::priorityAction($this->assessment, '5.1');
        ScoredEvidence::quotations($this->document, $regressive, [3, -3, 'constraint', 'constraint', 'constraint']);
        ScoredEvidence::quotations($this->document, $commitments, [1, 2, 2, 2, 3]);
        ScoredEvidence::quotations($this->document, $strong, [4, 4, 5, 3, 3]);

        $entries = collect((new EntryPointFinder(AssessmentSummary::for($this->assessment)))->all())
            ->map(fn ($found) => $found->pluck('priorityAction.id')->all());

        expect($entries[OpeningType::PerverseIncentive->value])->toBe([$regressive->id])
            ->and($entries[OpeningType::Commitment->value])->toBe([$commitments->id])
            ->and($entries[OpeningType::Constraint->value])->toBe([$regressive->id])
            ->and($entries[OpeningType::Exemplary->value])->toBe([$strong->id])
            ->and($entries[OpeningType::Gap->value])->toBe([$silent->id]);
    });

    it('puts the most severe regressive evidence first', function () {
        $mild = ScoredEvidence::priorityAction($this->assessment, '3.1');
        $severe = ScoredEvidence::priorityAction($this->assessment, '3.2');
        ScoredEvidence::quotations($this->document, $mild, [-1, -1, -1, 2, 2]);
        ScoredEvidence::quotations($this->document, $severe, [-4, 2, 2, 2, 2]);

        $perverse = (new EntryPointFinder(AssessmentSummary::for($this->assessment)))->all()[OpeningType::PerverseIncentive->value];

        expect($perverse->pluck('priorityAction.id')->all())->toBe([$severe->id, $mild->id]);
    });

    it('finds the policies that end around the assessment year', function (?int $endYear, bool $isWindow) {
        $this->document->update(['end_year' => $endYear]);
        ScoredEvidence::quotations($this->document, ScoredEvidence::priorityAction($this->assessment, '1.1'), [2]);

        $windows = (new EntryPointFinder(AssessmentSummary::for($this->assessment)))->all()[OpeningType::Window->value];

        expect($windows->pluck('policyDocument.id')->all())->toBe($isWindow ? [$this->document->id] : []);
    })->with([
        'ended two years before' => [2024, false],
        'ended last year' => [2025, true],
        'ends in two years' => [2028, true],
        'ends in three years' => [2029, false],
        'no end year' => [null, false],
    ]);
});
