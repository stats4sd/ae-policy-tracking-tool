<?php

use App\Enums\OpeningType;
use App\Filament\App\Pages\Summary;
use App\Models\Assessment;
use App\Models\PolicyDocument;
use App\Models\RecommendedAction;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\Support\ScoredEvidence;

beforeEach(function () {
    ScoredEvidence::scale();

    $this->user = User::factory()->create();
    $this->assessment = Assessment::factory()->create();
    $this->assessment->members()->attach($this->user->id);
    $this->document = PolicyDocument::factory()->create(['assessment_id' => $this->assessment->id, 'short_title' => 'Soil Policy']);

    $this->actingAs($this->user);
    Filament::setCurrentPanel(Filament::getPanel('app'));
    Filament::setTenant($this->assessment);
});

it('says so when there are no verified quotations yet', function () {
    livewire(Summary::class)
        ->assertSuccessful()
        ->assertSee('There are no verified quotations yet')
        ->assertDontSee('OPENINGS IN THE EVIDENCE');
});

it('shows the recommendation scores and the openings found in the evidence', function () {
    $action = ScoredEvidence::priorityAction($this->assessment, '3.3');
    ScoredEvidence::quotations($this->document, $action, [4, 5, -4]);

    $page = livewire(Summary::class)
        ->assertSuccessful()
        ->assertSee('1 regressive quotation in 1 document');

    $summary = $page->instance()->summary;

    expect($summary->index())->toBe(0.2)
        ->and($summary->profileOf($summary->recommendations()[3])->score())->toBe(1);
});

it('shows the regressive quotations of a priority action selected from a perverse incentive opening', function () {
    $action = ScoredEvidence::priorityAction($this->assessment, '3.3');
    [$supportive, $regressive] = ScoredEvidence::quotations($this->document, $action, [2, -3]);
    $supportive->update(['extract' => 'Farmers will be supported to diversify.']);
    $regressive->update(['extract' => 'Only certified seed may be sold.']);

    livewire(Summary::class)
        ->call('selectPriorityAction', '3.3', OpeningType::PerverseIncentive->value)
        ->assertSet('evidence', OpeningType::PerverseIncentive)
        ->assertSee('Only certified seed may be sold.')
        ->assertDontSee('Farmers will be supported to diversify.')
        ->call('showEvidence', OpeningType::Commitment->value)
        ->assertSee('Farmers will be supported to diversify.');
});

it('lists the kind of evidence with the most quotations until the reader chooses one', function () {
    $action = ScoredEvidence::priorityAction($this->assessment, '3.3');
    $other = ScoredEvidence::priorityAction($this->assessment, '3.4');
    [$regressive] = ScoredEvidence::quotations($this->document, $action, [-3, 2, 1]);
    $regressive->update(['extract' => 'Only certified seed may be sold.']);
    ScoredEvidence::quotations($this->document, $other, [-2]);

    livewire(Summary::class)
        ->call('selectPriorityAction', '3.3')
        ->assertSet('shownEvidence', OpeningType::Commitment)
        ->assertDontSee('Only certified seed may be sold.')
        ->call('showEvidence', OpeningType::PerverseIncentive->value)
        ->assertSee('Only certified seed may be sold.')
        ->call('selectPriorityAction', '3.4')
        ->assertSet('evidence', null)
        ->assertSet('shownEvidence', OpeningType::PerverseIncentive);
});

it('says how many quotations are left out only when the list is cut short', function () {
    $action = ScoredEvidence::priorityAction($this->assessment, '3.3');
    ScoredEvidence::quotations($this->document, $action, array_fill(0, Summary::EVIDENCE_LIMIT, 2));

    livewire(Summary::class)
        ->call('selectPriorityAction', '3.3')
        ->assertDontSee('Showing '.Summary::EVIDENCE_LIMIT.' of');

    ScoredEvidence::quotations($this->document, $action, [2]);

    livewire(Summary::class)
        ->call('selectPriorityAction', '3.3')
        ->assertSee('Showing '.Summary::EVIDENCE_LIMIT.' of '.(Summary::EVIDENCE_LIMIT + 1).' quotations');
});

it('opens when the address names a kind of evidence that does not exist', function () {
    Livewire::withQueryParams(['evidence' => 'nonsense'])
        ->test(Summary::class)
        ->assertSuccessful()
        ->assertSet('evidence', null);
});

describe('recommended actions', function () {
    it('adds one, starting from an entry point', function () {
        $action = ScoredEvidence::priorityAction($this->assessment, '3.3');

        livewire(Summary::class, ['prep' => true])
            ->mountAction('addRecommended', ['opening_type' => 'perverse_incentive', 'title' => 'Draft wording', 'priority_action_id' => $action->id])
            ->assertSchemaStateSet(['title' => 'Draft wording', 'priority_action_id' => $action->id])
            ->fillForm(['title' => 'Redirect the fertiliser subsidy'])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $created = $this->assessment->recommendedActions()->sole();

        expect($created->title)->toBe('Redirect the fertiliser subsidy')
            ->and($created->opening_type)->toBe(OpeningType::PerverseIncentive)
            ->and($created->priority_action_id)->toBe($action->id);
    });

    it('needs a kind of opening and a title', function () {
        livewire(Summary::class, ['prep' => true])
            ->callAction('addRecommended', ['opening_type' => null, 'title' => null])
            ->assertHasFormErrors(['opening_type' => 'required', 'title' => 'required']);
    });

    it('shows them in the order the team set, and reorders them', function () {
        $first = RecommendedAction::factory()->create(['assessment_id' => $this->assessment->id, 'title' => 'First action', 'sort_order' => 1]);
        $second = RecommendedAction::factory()->create(['assessment_id' => $this->assessment->id, 'title' => 'Second action', 'sort_order' => 2]);

        livewire(Summary::class, ['prep' => true])
            ->assertCanSeeTableRecords([$first, $second], inOrder: true)
            ->callAction('reorderRecommendedActions')
            ->assertSet('isTableReordering', true)
            ->call('reorderTable', [(string) $second->id, (string) $first->id])
            ->assertCanSeeTableRecords([$second, $first], inOrder: true);
    });

    it('edits and deletes its own', function () {
        $own = RecommendedAction::factory()->create(['assessment_id' => $this->assessment->id, 'title' => 'Old wording']);

        livewire(Summary::class, ['prep' => true])
            ->callAction(TestAction::make(EditAction::class)->table($own), ['title' => 'New wording'])
            ->assertHasNoFormErrors();

        expect($own->fresh()->title)->toBe('New wording');

        livewire(Summary::class, ['prep' => true])
            ->callAction(TestAction::make(DeleteAction::class)->table($own));

        expect($own->fresh())->toBeNull();
    });

    it('does not list, edit or delete those of another assessment', function () {
        $foreign = RecommendedAction::factory()->create(['title' => 'Not ours']);

        $page = livewire(Summary::class, ['prep' => true])->assertCanNotSeeTableRecords([$foreign]);

        try {
            $page->callAction(TestAction::make(DeleteAction::class)->table($foreign));
        } catch (Throwable) {
            // Whether the record is refused quietly or loudly, it must survive.
        }

        expect($foreign->fresh())->not->toBeNull();
    });

    it('changes nothing while the team is not writing recommended actions', function () {
        $first = RecommendedAction::factory()->create(['assessment_id' => $this->assessment->id, 'title' => 'First action', 'sort_order' => 1]);
        $second = RecommendedAction::factory()->create(['assessment_id' => $this->assessment->id, 'title' => 'Second action', 'sort_order' => 2]);

        livewire(Summary::class)
            ->assertActionHidden('addRecommended')
            ->assertActionHidden('reorderRecommendedActions')
            ->assertActionHidden(TestAction::make(EditAction::class)->table($first))
            ->assertActionHidden(TestAction::make(DeleteAction::class)->table($first))
            ->call('reorderTable', [(string) $second->id, (string) $first->id])
            ->call('mountAction', 'addRecommended', ['opening_type' => 'gap', 'title' => 'Slipped in'])
            ->call('callMountedAction')
            ->call('mountAction', 'delete', [], ['table' => true, 'recordKey' => (string) $first->id])
            ->call('callMountedAction');

        expect($this->assessment->recommendedActions()->pluck('title')->all())->toBe(['First action', 'Second action']);
    });
});
