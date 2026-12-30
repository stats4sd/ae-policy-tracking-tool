<?php

use App\Filament\App\Resources\Extracts\Pages\ListExtracts;
use App\Models\Assessment;
use App\Models\Extract;
use App\Models\PolicyDocument;
use App\Models\PriorityAction;
use App\Models\Recommendation;
use App\Models\Theme;
use App\Models\User;
use Filament\Facades\Filament;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->assessment = Assessment::factory()->create();
    $this->assessment->members()->attach($this->user->id);

    // A priority action takes its recommendation from its code, so recommendations 1 to 5 must exist.
    foreach (range(1, 5) as $id) {
        Recommendation::factory()->create(['id' => $id]);
    }

    $this->actingAs($this->user);
    Filament::setCurrentPanel(Filament::getPanel('app'));
    Filament::setTenant($this->assessment);
});

describe('ListExtracts', function () {

    it('renders the list page', function () {
        livewire(ListExtracts::class)
            ->assertSuccessful();
    });

    it('shows extracts belonging to the current assessment', function () {
        $document = PolicyDocument::factory()->create(['assessment_id' => $this->assessment->id]);
        $extract = Extract::factory()->create([
            'policy_document_id' => $document->id,
            'extract' => 'This is a relevant policy extract.',
        ]);

        livewire(ListExtracts::class)
            ->assertCanSeeTableRecords([$extract]);
    });

    it('shows only extracts from the current assessment', function () {
        $document = PolicyDocument::factory()->create(['assessment_id' => $this->assessment->id]);
        $extract = Extract::factory()->create(['policy_document_id' => $document->id]);

        $otherAssessment = Assessment::factory()->create();
        $otherDocument = PolicyDocument::factory()->create(['assessment_id' => $otherAssessment->id]);
        Extract::factory()->create(['policy_document_id' => $otherDocument->id]);

        livewire(ListExtracts::class)
            ->assertCanSeeTableRecords([$extract])
            ->assertCountTableRecords(1);
    });

    it('shows the list of themes in a table when filtering by theme', function () {
        $document = PolicyDocument::factory()->create(['assessment_id' => $this->assessment->id]);
        $extract = Extract::factory()->create(['policy_document_id' => $document->id]);

        $priorityAction = PriorityAction::factory()->create(['assessment_id' => $this->assessment->id]);
        $theme = Theme::factory()->create([
            'assessment_id' => $this->assessment->id,
            'priority_action_id' => $priorityAction->id,
        ]);
        $extract->priorityActions()->attach($priorityAction->id);

        $this->get(route('filament.app.resources.extracts.index', [
            'tenant' => $this->assessment->id,
            'tab' => $priorityAction->id,
        ]))->assertSee($theme->name);
    });

    it('does not show themes from a different assessment', function () {
        $document = PolicyDocument::factory()->create(['assessment_id' => $this->assessment->id]);
        $extract = Extract::factory()->create(['policy_document_id' => $document->id]);

        $priorityAction = PriorityAction::factory()->create(['assessment_id' => $this->assessment->id]);
        $extract->priorityActions()->attach($priorityAction->id);

        $otherAssessment = Assessment::factory()->create();
        $otherPriorityAction = PriorityAction::factory()->create(['assessment_id' => $otherAssessment->id]);
        $otherTheme = Theme::factory()->create([
            'assessment_id' => $otherAssessment->id,
            'priority_action_id' => $otherPriorityAction->id,
        ]);

        $this->get(route('filament.app.resources.extracts.index', [
            'tenant' => $this->assessment->id,
            'tab' => $priorityAction->id,
        ]))->assertDontSee($otherTheme->name);
    });

    it('uses the first priority action of the assessment when no tab is given', function () {
        $second = PriorityAction::factory()->create(['assessment_id' => $this->assessment->id, 'code' => '2.1']);
        $first = PriorityAction::factory()->create(['assessment_id' => $this->assessment->id, 'code' => '1.3']);

        livewire(ListExtracts::class)
            ->assertSet('activeTab', (string) $first->id);
    });

    it('ignores a tab that belongs to another assessment', function () {
        $own = PriorityAction::factory()->create(['assessment_id' => $this->assessment->id]);
        $otherAssessment = Assessment::factory()->create();
        $foreign = PriorityAction::factory()->create(['assessment_id' => $otherAssessment->id]);

        livewire(ListExtracts::class, ['activeTab' => (string) $foreign->id])
            ->assertSet('activeTab', (string) $own->id);
    });

    it('ignores a tab that is not a number', function () {
        $own = PriorityAction::factory()->create(['assessment_id' => $this->assessment->id]);

        livewire(ListExtracts::class, ['activeTab' => '1abc'])
            ->assertSet('activeTab', (string) $own->id);
    });

    it('shows the code of the priority action in the heading', function () {
        $own = PriorityAction::factory()->create(['assessment_id' => $this->assessment->id, 'code' => '3.2']);

        $this->get(route('filament.app.resources.extracts.index', ['tenant' => $this->assessment->id, 'tab' => $own->id]))
            ->assertSee('3.2 - '.$own->short_name);
    });

    it('lists the priority actions of the assessment in the navigation, in natural order', function () {
        PriorityAction::factory()->create(['assessment_id' => $this->assessment->id, 'code' => '4.10', 'short_name' => 'Tenth action']);
        PriorityAction::factory()->create(['assessment_id' => $this->assessment->id, 'code' => '4.9', 'short_name' => 'Ninth action']);
        $otherAssessment = Assessment::factory()->create();
        PriorityAction::factory()->create(['assessment_id' => $otherAssessment->id, 'code' => '4.8', 'short_name' => 'Foreign action']);

        $this->get(route('filament.app.resources.extracts.index', ['tenant' => $this->assessment->id]))
            ->assertSeeInOrder(['4.9 - Ninth action', '4.10 - Tenth action'])
            ->assertDontSee('Foreign action');
    });

});
