<?php

use App\Filament\App\Clusters\Setup\Resources\PriorityActions\Pages\ListPriorityActions;
use App\Models\Assessment;
use App\Models\Extract;
use App\Models\PriorityAction;
use App\Models\Recommendation;
use App\Models\SearchTerm;
use App\Models\Theme;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;

beforeEach(function () {
    foreach ([1, 2, 3, 4, 5] as $id) {
        Recommendation::factory()->create(['id' => $id]);
    }

    $this->assessment = Assessment::factory()->create();
    $this->member = User::factory()->create();
    $this->admin = User::factory()->create();
    $this->assessment->members()->attach($this->member->id);
    $this->assessment->members()->attach($this->admin->id, ['is_admin' => true]);

    // Filament needs a signed-in user to set the tenant. Each test then signs in as the user it needs.
    $this->actingAs($this->admin);
    Filament::setCurrentPanel(Filament::getPanel('app'));
    Filament::setTenant($this->assessment);

    $this->action = PriorityAction::factory()->create([
        'assessment_id' => $this->assessment->id,
        'code' => '1.1',
        'short_name' => 'Original',
    ]);
});

describe('Setup / Priority Actions list', function () {

    it('lets a member see the list but not change it', function () {
        $this->actingAs($this->member);

        livewire(ListPriorityActions::class)
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$this->action])
            ->assertTableActionHidden('edit', $this->action)
            ->assertTableActionHidden('delete', $this->action)
            ->assertActionHidden(CreateAction::class);
    });

    it('does not let a member create, edit or delete', function () {
        $this->actingAs($this->member);

        // Calling a hidden action makes the Livewire test helper fail. Either way, nothing may change.
        $attempts = [
            fn () => livewire(ListPriorityActions::class)->callAction(CreateAction::class, ['code' => '1.9', 'short_name' => 'x', 'name' => 'y']),
            fn () => livewire(ListPriorityActions::class)->callTableAction('edit', $this->action, ['code' => '1.1', 'short_name' => 'Hacked', 'name' => 'y']),
            fn () => livewire(ListPriorityActions::class)->callTableAction('delete', $this->action),
        ];

        foreach ($attempts as $attempt) {
            try {
                $attempt();
            } catch (Throwable) {
            }
        }

        expect($this->action->fresh())->not->toBeNull()
            ->and($this->action->fresh()->short_name)->toBe('Original')
            ->and(PriorityAction::where('code', '1.9')->exists())->toBeFalse();
    });

    it('lists only the priority actions of this assessment', function () {
        $this->actingAs($this->admin);
        $other = PriorityAction::factory()->create(['assessment_id' => Assessment::factory()->create()->id]);

        livewire(ListPriorityActions::class)
            ->assertCanSeeTableRecords([$this->action])
            ->assertCanNotSeeTableRecords([$other]);
    });

    it('shows the counts of what uses a priority action', function () {
        $this->actingAs($this->admin);
        SearchTerm::factory()->create(['assessment_id' => $this->assessment->id, 'priority_action_id' => $this->action->id]);

        livewire(ListPriorityActions::class)
            ->assertTableColumnStateSet('search_terms_count', 1, $this->action);
    });
});

describe('Setup / Priority Actions as an assessment admin', function () {

    beforeEach(fn () => $this->actingAs($this->admin));

    it('creates a priority action in the current assessment', function () {
        livewire(ListPriorityActions::class)
            ->callAction(CreateAction::class, ['code' => '4.6', 'short_name' => 'New one', 'name' => 'A new priority action'])
            ->assertHasNoActionErrors();

        $created = PriorityAction::where('code', '4.6')->sole();

        expect($created->assessment_id)->toBe($this->assessment->id)
            ->and($created->recommendation_id)->toBe(4)
            ->and($created->number)->toBe(6)
            ->and($created->default_priority_action_id)->toBeNull();
    });

    it('sorts a new 4.10 after 4.9', function () {
        PriorityAction::factory()->create(['assessment_id' => $this->assessment->id, 'code' => '4.9']);

        livewire(ListPriorityActions::class)
            ->callAction(CreateAction::class, ['code' => '4.10', 'short_name' => 'Ten', 'name' => 'Tenth']);

        expect($this->assessment->priorityActions()->where('recommendation_id', 4)->ordered()->pluck('code')->all())
            ->toBe(['4.9', '4.10']);
    });

    it('renames a priority action', function () {
        livewire(ListPriorityActions::class)
            ->callTableAction('edit', $this->action, ['code' => '1.1', 'short_name' => 'Renamed', 'name' => 'New description'])
            ->assertHasNoTableActionErrors();

        expect($this->action->fresh())->short_name->toBe('Renamed')->name->toBe('New description');
    });

    it('renumbers a priority action and keeps its links', function () {
        $extract = Extract::factory()->create();
        $extract->priorityActions()->attach($this->action->id);

        livewire(ListPriorityActions::class)
            ->callTableAction('edit', $this->action, ['code' => '2.7', 'short_name' => 'Moved', 'name' => 'Moved'])
            ->assertHasNoTableActionErrors();

        $fresh = $this->action->fresh();

        expect($fresh->code)->toBe('2.7')
            ->and($fresh->recommendation_id)->toBe(2)
            ->and($fresh->number)->toBe(7)
            ->and($fresh->extracts()->pluck('extracts.id')->all())->toBe([$extract->id]);
    });

    it('rejects a bad code, a duplicate code and an unknown recommendation', function (string $code) {
        PriorityAction::factory()->create(['assessment_id' => $this->assessment->id, 'code' => '1.2']);

        livewire(ListPriorityActions::class)
            ->callAction(CreateAction::class, ['code' => $code, 'short_name' => 'x', 'name' => 'y'])
            ->assertHasActionErrors(['code']);

        expect(PriorityAction::where('assessment_id', $this->assessment->id)->count())->toBe(2);
    })->with(['1', '1.', 'a.1', '1.2.3', '1.2', '9.1', '12345.1']);

    it('allows the same code in another assessment', function () {
        PriorityAction::factory()->create(['assessment_id' => Assessment::factory()->create()->id, 'code' => '4.6']);

        livewire(ListPriorityActions::class)
            ->callAction(CreateAction::class, ['code' => '4.6', 'short_name' => 'x', 'name' => 'y'])
            ->assertHasNoActionErrors();
    });

    it('allows keeping the code when editing', function () {
        livewire(ListPriorityActions::class)
            ->callTableAction('edit', $this->action, ['code' => '1.1', 'short_name' => 'Same code', 'name' => 'y'])
            ->assertHasNoTableActionErrors();
    });

    it('deletes a priority action that is not in use, with its search terms', function () {
        $term = SearchTerm::factory()->create(['assessment_id' => $this->assessment->id, 'priority_action_id' => $this->action->id]);

        livewire(ListPriorityActions::class)
            ->callTableAction('delete', $this->action);

        expect(PriorityAction::find($this->action->id))->toBeNull()
            ->and(SearchTerm::find($term->id))->toBeNull();
    });

    it('does not delete a priority action that has extracts', function () {
        Extract::factory()->create()->priorityActions()->attach($this->action->id);

        livewire(ListPriorityActions::class)
            ->assertTableActionDisabled('delete', $this->action)
            ->callTableAction('delete', $this->action);

        expect(PriorityAction::find($this->action->id))->not->toBeNull();
    });

    it('does not delete a priority action that has themes', function () {
        Theme::factory()->create(['priority_action_id' => $this->action->id]);

        livewire(ListPriorityActions::class)
            ->assertTableActionDisabled('delete', $this->action);

        expect(PriorityAction::find($this->action->id))->not->toBeNull();
    });

    it('does not change a priority action of another assessment', function () {
        $other = PriorityAction::factory()->create(['assessment_id' => Assessment::factory()->create()->id, 'short_name' => 'Theirs']);

        try {
            livewire(ListPriorityActions::class)
                ->callTableAction('edit', $other, ['code' => $other->code, 'short_name' => 'Mine now', 'name' => 'y']);
        } catch (Throwable) {
            // The record is not in this assessment's list, so the action cannot be mounted. That is the point.
        }

        expect($other->fresh()->short_name)->toBe('Theirs');
    });
});

describe('Setup / Priority Actions permissions', function () {

    it('treats a platform admin as an assessment admin', function () {
        $platformAdmin = User::factory()->create();
        $platformAdmin->assignRole('admin');
        $this->actingAs($platformAdmin);

        livewire(ListPriorityActions::class)
            ->assertTableActionVisible('edit', $this->action);
    });

    it('does not let an admin of another assessment change this one', function () {
        $stranger = User::factory()->create();
        Assessment::factory()->create()->members()->attach($stranger->id, ['is_admin' => true]);
        $this->actingAs($stranger);

        expect(User::find($stranger->id)->isAssessmentAdmin($this->assessment))->toBeFalse();
    });
});
