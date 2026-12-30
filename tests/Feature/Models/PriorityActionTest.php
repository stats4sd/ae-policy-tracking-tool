<?php

use App\Models\Assessment;
use App\Models\DefaultPriorityAction;
use App\Models\DefaultSearchTerm;
use App\Models\Extract;
use App\Models\PolicyDocument;
use App\Models\PriorityAction;
use App\Models\Recommendation;
use App\Models\Statement;
use App\Models\Theme;
use Illuminate\Database\QueryException;

beforeEach(function () {
    // A priority action takes its recommendation from its code, so these recommendations must exist.
    foreach (range(1, 5) as $id) {
        Recommendation::factory()->create(['id' => $id]);
    }
});

describe('Copying the default list to a new assessment', function () {

    it('gives a new assessment its own copy of every default priority action', function () {
        $first = DefaultPriorityAction::factory()->create(['code' => '1.1']);
        $second = DefaultPriorityAction::factory()->create(['code' => '4.5']);

        $assessment = Assessment::factory()->create();

        $copies = $assessment->priorityActions()->ordered()->get();
        expect($copies->pluck('code')->all())->toBe(['1.1', '4.5'])
            ->and($copies->pluck('default_priority_action_id')->all())->toBe([$first->id, $second->id])
            ->and($copies->first()->name)->toBe($first->name)
            ->and($copies->first()->short_name)->toBe($first->short_name)
            ->and($copies->pluck('assessment_id')->unique()->all())->toBe([$assessment->id]);
    });

    it('copies the default search terms onto the right copy, with every translation', function () {
        $first = DefaultPriorityAction::factory()->create(['code' => '1.1']);
        $second = DefaultPriorityAction::factory()->create(['code' => '2.1']);
        DefaultSearchTerm::factory()->create(['default_priority_action_id' => $first->id, 'phrase' => ['en' => 'agroecology', 'fr' => 'agroécologie']]);
        DefaultSearchTerm::factory()->create(['default_priority_action_id' => $second->id, 'phrase' => ['en' => 'data']]);

        $assessment = Assessment::factory()->create();

        $firstCopy = $assessment->priorityActions()->where('code', '1.1')->first();
        $secondCopy = $assessment->priorityActions()->where('code', '2.1')->first();
        expect($firstCopy->searchTerms)->toHaveCount(1)
            ->and($firstCopy->searchTerms->first()->getTranslations('phrase'))->toBe(['en' => 'agroecology', 'fr' => 'agroécologie'])
            ->and($firstCopy->searchTerms->first()->assessment_id)->toBe($assessment->id)
            ->and($secondCopy->searchTerms->pluck('phrase')->all())->toBe(['data']);
    });

    it('keeps each assessment\'s list separate', function () {
        DefaultPriorityAction::factory()->create(['code' => '1.1']);

        $one = Assessment::factory()->create();
        $two = Assessment::factory()->create();
        $one->priorityActions()->first()->update(['code' => '5.1', 'short_name' => 'Renamed by assessment one']);

        expect($two->priorityActions()->sole()->code)->toBe('1.1')
            ->and($two->priorityActions()->sole()->short_name)->not->toBe('Renamed by assessment one')
            ->and(DefaultPriorityAction::sole()->code)->toBe('1.1');
    });

    it('does not change existing assessments when the default list changes later', function () {
        $default = DefaultPriorityAction::factory()->create(['code' => '1.1']);
        $assessment = Assessment::factory()->create();

        $default->update(['short_name' => 'Changed later']);
        DefaultPriorityAction::factory()->create(['code' => '2.1']);

        expect($assessment->priorityActions()->count())->toBe(1)
            ->and($assessment->priorityActions()->sole()->short_name)->not->toBe('Changed later');
    });

    it('creates an assessment with no priority actions when there is no default list', function () {
        expect(Assessment::factory()->create()->priorityActions()->count())->toBe(0);
    });

    it('refuses to copy the default list twice into the same assessment', function () {
        DefaultPriorityAction::factory()->create(['code' => '1.1']);
        $assessment = Assessment::factory()->create();

        // The unique (assessment, code) rule stops a second copy from creating duplicates.
        expect(fn () => $assessment->copyDefaultPriorityActions())->toThrow(QueryException::class)
            ->and($assessment->priorityActions()->count())->toBe(1);
    });

});

describe('The code of a priority action', function () {

    it('sets the recommendation and the number from the code', function () {
        $assessment = Assessment::factory()->create();

        $priorityAction = PriorityAction::factory()->create(['assessment_id' => $assessment->id, 'code' => '3.12']);

        expect($priorityAction->recommendation_id)->toBe(3)
            ->and($priorityAction->number)->toBe(12);
    });

    it('moves the priority action to another recommendation when it is renumbered', function () {
        $priorityAction = PriorityAction::factory()->create(['code' => '1.4']);

        $priorityAction->update(['code' => '5.1']);

        expect($priorityAction->fresh()->recommendation_id)->toBe(5)
            ->and($priorityAction->fresh()->number)->toBe(1);
    });

    it('ignores a recommendation that is set by hand when the code says otherwise', function () {
        $priorityAction = PriorityAction::factory()->create(['code' => '2.1', 'recommendation_id' => 4]);

        expect($priorityAction->recommendation_id)->toBe(2);
    });

    it('rejects a code that is not recommendation.number', function (string $code) {
        expect(fn () => PriorityAction::factory()->create(['code' => $code]))
            ->toThrow(InvalidArgumentException::class);
    })->with(['abc', '1', '1.', '.2', '1.2.3', '1,2', ' 1.2', '']);

    it('is unique within an assessment, but another assessment can use the same code', function () {
        $assessment = Assessment::factory()->create();
        PriorityAction::factory()->create(['assessment_id' => $assessment->id, 'code' => '1.1']);

        expect(fn () => PriorityAction::factory()->create(['assessment_id' => $assessment->id, 'code' => '1.1']))
            ->toThrow(QueryException::class);

        $other = PriorityAction::factory()->create(['assessment_id' => Assessment::factory()->create()->id, 'code' => '1.1']);
        expect($other->exists)->toBeTrue();
    });

    it('sorts in natural order, so 4.10 comes after 4.9', function () {
        $assessment = Assessment::factory()->create();
        foreach (['4.10', '1.2', '4.9', '1.10', '1.1', '5.1', '4.2'] as $code) {
            PriorityAction::factory()->create(['assessment_id' => $assessment->id, 'code' => $code]);
        }

        expect($assessment->priorityActions()->ordered()->pluck('code')->all())
            ->toBe(['1.1', '1.2', '1.10', '4.2', '4.9', '4.10', '5.1']);
    });

    it('builds the display names from the code', function () {
        $priorityAction = PriorityAction::factory()->create(['code' => '2.3', 'short_name' => 'Assess and document']);

        expect($priorityAction->fresh()->code_and_short_name)->toBe('2.3 - Assess and document');
    });

});

describe('Deleting a priority action', function () {

    it('is allowed when nothing uses it', function () {
        $priorityAction = PriorityAction::factory()->create();

        $priorityAction->delete();

        $this->assertDatabaseMissing('priority_actions', ['id' => $priorityAction->id]);
    });

    it('is refused while an extract is linked to it', function () {
        $assessment = Assessment::factory()->create();
        $priorityAction = PriorityAction::factory()->create(['assessment_id' => $assessment->id]);
        $document = PolicyDocument::factory()->create(['assessment_id' => $assessment->id]);
        Extract::factory()->create(['policy_document_id' => $document->id])->priorityActions()->attach($priorityAction->id);

        expect(fn () => $priorityAction->delete())->toThrow(DomainException::class);
        $this->assertDatabaseHas('priority_actions', ['id' => $priorityAction->id]);
    });

    it('is refused while a statement uses it', function () {
        $assessment = Assessment::factory()->create();
        $priorityAction = PriorityAction::factory()->create(['assessment_id' => $assessment->id]);
        Statement::factory()->create(['assessment_id' => $assessment->id, 'priority_action_id' => $priorityAction->id]);

        expect(fn () => $priorityAction->delete())->toThrow(DomainException::class);
    });

    it('is refused while a theme uses it', function () {
        $assessment = Assessment::factory()->create();
        $priorityAction = PriorityAction::factory()->create(['assessment_id' => $assessment->id]);
        Theme::factory()->create(['assessment_id' => $assessment->id, 'priority_action_id' => $priorityAction->id]);

        expect(fn () => $priorityAction->delete())->toThrow(DomainException::class);
    });

    it('removes its search terms with it', function () {
        $assessment = Assessment::factory()->create();
        $priorityAction = PriorityAction::factory()->create(['assessment_id' => $assessment->id]);
        $priorityAction->searchTerms()->create(['assessment_id' => $assessment->id, 'phrase' => ['en' => 'soil']]);

        $priorityAction->delete();

        $this->assertDatabaseMissing('search_terms', ['assessment_id' => $assessment->id]);
    });

    it('is not blocked for an assessment that is deleted for good', function () {
        $assessment = Assessment::factory()->create();
        $priorityAction = PriorityAction::factory()->create(['assessment_id' => $assessment->id]);
        Theme::factory()->create(['assessment_id' => $assessment->id, 'priority_action_id' => $priorityAction->id]);

        $assessment->forceDelete();

        $this->assertDatabaseMissing('priority_actions', ['id' => $priorityAction->id]);
        $this->assertDatabaseMissing('themes', ['priority_action_id' => $priorityAction->id]);
    });

});

describe('Priority actions of one assessment', function () {

    it('are the only ones returned by the assessment', function () {
        $one = Assessment::factory()->create();
        $two = Assessment::factory()->create();
        $mine = PriorityAction::factory()->create(['assessment_id' => $one->id]);
        PriorityAction::factory()->create(['assessment_id' => $two->id]);

        expect($one->priorityActions->pluck('id')->all())->toBe([$mine->id])
            ->and(PriorityAction::forAssessment($one)->pluck('id')->all())->toBe([$mine->id])
            ->and(PriorityAction::forAssessment($one->id)->count())->toBe(1);
    });

});

it('is shown by its short name, or by its name when it has no short name', function (?string $shortName, string $expected) {
    $priorityAction = PriorityAction::factory()->make(['name' => 'Support farmer seed systems', 'short_name' => $shortName]);

    expect($priorityAction->display_name)->toBe($expected);
})->with([
    'with a short name' => ['Seed systems', 'Seed systems'],
    'without a short name' => [null, 'Support farmer seed systems'],
    'with an empty short name' => ['', 'Support farmer seed systems'],
]);
