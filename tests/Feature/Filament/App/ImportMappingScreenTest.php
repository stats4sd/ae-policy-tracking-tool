<?php

use App\Enums\ImportCodeTarget;
use App\Enums\ImportMatchStatus;
use App\Filament\App\Resources\Imports\ImportResource;
use App\Filament\App\Resources\Imports\Pages\ListImports;
use App\Filament\App\Resources\Imports\Pages\ViewImport;
use App\Filament\App\Resources\Imports\RelationManagers\CodesRelationManager;
use App\Filament\App\Resources\Imports\RelationManagers\DocumentsRelationManager;
use App\Filament\App\Resources\Imports\RelationManagers\PriorityActionsRelationManager;
use App\Models\Assessment;
use App\Models\DefaultPriorityAction;
use App\Models\DocumentType;
use App\Models\Extract;
use App\Models\Import;
use App\Models\Score;
use App\Models\User;
use Filament\Facades\Filament;
use Tests\Support\MappingFixtures;

beforeEach(function () {
    MappingFixtures::seedReferenceData();

    $this->assessment = Assessment::factory()->create();
    $this->member = User::factory()->create();
    $this->admin = User::factory()->create();
    $this->assessment->members()->attach($this->member->id);
    $this->assessment->members()->attach($this->admin->id, ['is_admin' => true]);

    $this->actingAs($this->admin);
    Filament::setCurrentPanel(Filament::getPanel('app'));
    Filament::setTenant($this->assessment);

    $this->import = MappingFixtures::import([], $this->assessment);
});

function codesTable(Import $import)
{
    return livewire(CodesRelationManager::class, ['ownerRecord' => $import, 'pageClass' => ViewImport::class]);
}

describe('who can see the imports', function () {
    it('shows the imports to an assessment admin', function () {
        livewire(ListImports::class)->assertSuccessful()->assertCanSeeTableRecords([$this->import]);
        expect(ImportResource::canViewAny())->toBeTrue();
    });

    it('shows the imports to a member who is not an admin, without the mapping tables and actions', function () {
        $this->actingAs($this->member);

        expect(ImportResource::canViewAny())->toBeTrue()->and(ImportResource::userCanManage())->toBeFalse()
            ->and(CodesRelationManager::canViewForRecord($this->import, ViewImport::class))->toBeFalse();
        livewire(ListImports::class)->assertSuccessful()->assertCanSeeTableRecords([$this->import])->assertActionHidden('upload');
        livewire(ViewImport::class, ['record' => $this->import->id])
            ->assertSuccessful()
            ->assertSee('An admin of the assessment checks and confirms it.')
            ->assertActionHidden('confirmMapping')
            ->assertActionHidden('proposeAgain')
            ->assertActionHidden('rollBack');
    });

    it('hides the imports from someone who is not a member of the assessment', function () {
        $this->actingAs(User::factory()->create());

        expect(ImportResource::canViewAny())->toBeFalse();
        livewire(ListImports::class)->assertForbidden();
        livewire(ViewImport::class, ['record' => $this->import->id])->assertForbidden();
    });

    it('shows the Imports link in the sidebar of Setup to every member', function () {
        $url = ImportResource::getUrl('index');

        $this->get(route('filament.app.setup.pages.team-members', $this->assessment))->assertOk()->assertSee($url);
        // It is no longer in the top bar.
        $this->get(route('filament.app.resources.policy-documents.index', $this->assessment))->assertOk()->assertDontSee($url);

        $this->actingAs($this->member);
        $this->get(route('filament.app.setup.pages.team-members', $this->assessment))->assertOk()->assertSee($url);
    });

    it('shows only the imports of the current assessment', function () {
        $other = MappingFixtures::import();

        livewire(ListImports::class)->assertCanNotSeeTableRecords([$other]);
    });

    it('does not let a member change a code even by calling the action directly', function () {
        $code = MappingFixtures::code($this->import, 'APIIS 4.1_Aligned', ['target_type' => ImportCodeTarget::Unmapped, 'match_status' => ImportMatchStatus::Unmapped]);
        $this->actingAs($this->member);

        try {
            codesTable($this->import)->callTableAction('editCode', $code, ['target_type' => 'ignore']);
        } catch (Throwable) {
            // The component refuses a member in its own way. What counts is that nothing changed.
        }

        expect($code->fresh()->target_type)->toBe(ImportCodeTarget::Unmapped);
    });
});

describe('the mapping screen', function () {
    it('shows the summary, problems and the three tables', function () {
        MappingFixtures::code($this->import, 'Some code', ['target_type' => ImportCodeTarget::Unmapped, 'match_status' => ImportMatchStatus::Unmapped]);

        livewire(ViewImport::class, ['record' => $this->import->id])
            ->assertSuccessful()
            ->assertSee('1 codes')
            ->assertSee('choose what it becomes');
    });

    it('lists the codes, the documents and the assessment\'s actions', function () {
        $code = MappingFixtures::code($this->import, 'A code');
        $document = MappingFixtures::document($this->import, 'A document');

        codesTable($this->import)->assertCanSeeTableRecords([$code]);
        livewire(DocumentsRelationManager::class, ['ownerRecord' => $this->import, 'pageClass' => ViewImport::class])->assertCanSeeTableRecords([$document]);
        livewire(PriorityActionsRelationManager::class, ['ownerRecord' => $this->import, 'pageClass' => ViewImport::class])
            ->assertCanSeeTableRecords($this->assessment->priorityActions()->get());
    });
});

describe('the codes table', function () {
    it('confirms an amber row', function () {
        $code = MappingFixtures::code($this->import, 'Some action', [
            'target_type' => ImportCodeTarget::PriorityAction, 'match_status' => ImportMatchStatus::Suggested,
            'proposed_code' => '1.1', 'proposed_short_name' => 'x',
        ]);

        codesTable($this->import)->callTableAction('confirmCode', $code)->assertHasNoTableActionErrors();

        $code->refresh();
        expect($code->confirmed_at)->not->toBeNull()
            ->and($code->confirmed_by_id)->toBe($this->admin->id)
            ->and($code->match_status)->toBe(ImportMatchStatus::Matched);
    });

    it('offers no confirm button on a green row or an undecided one', function () {
        $green = MappingFixtures::code($this->import, 'Green', ['target_type' => ImportCodeTarget::Ignore, 'match_status' => ImportMatchStatus::Matched]);
        $red = MappingFixtures::code($this->import, 'Red', ['target_type' => ImportCodeTarget::Unmapped, 'match_status' => ImportMatchStatus::Unmapped]);

        codesTable($this->import)
            ->assertTableActionHidden('confirmCode', $green)
            ->assertTableActionHidden('confirmCode', $red);
    });

    it('maps a code to a score, and the edit does not confirm it', function () {
        $code = MappingFixtures::code($this->import, 'APIIS 4.1_Aligned', ['target_type' => ImportCodeTarget::Unmapped, 'match_status' => ImportMatchStatus::Unmapped]);
        $score = Score::where('score', 4)->first();

        codesTable($this->import)->callTableAction('editCode', $code, ['target_type' => 'score', 'score_id' => $score->id])->assertHasNoTableActionErrors();

        $code->refresh();
        expect($code->target_type)->toBe(ImportCodeTarget::Score)
            ->and($code->score_id)->toBe($score->id)
            ->and($code->confirmed_at)->toBeNull()
            ->and($code->match_status)->toBe(ImportMatchStatus::Suggested);

        codesTable($this->import)->callTableAction('confirmCode', $code)->assertHasNoTableActionErrors();
        expect($code->fresh()->confirmed_at)->not->toBeNull()->and($code->fresh()->match_status)->toBe(ImportMatchStatus::Matched);
    });

    it('needs a score for a score code', function () {
        $code = MappingFixtures::code($this->import, 'APIIS 4.1_Aligned');

        codesTable($this->import)->callTableAction('editCode', $code, ['target_type' => 'score', 'score_id' => null])->assertHasTableActionErrors(['score_id' => 'required']);
    });

    it('maps a code to a priority action and clears the score', function () {
        $default = DefaultPriorityAction::where('code', '1.1')->first();
        $code = MappingFixtures::code($this->import, 'Some action', ['score_id' => Score::first()->id]);

        codesTable($this->import)->callTableAction('editCode', $code, [
            'target_type' => 'priority_action',
            'default_priority_action_id' => $default->id,
            'proposed_code' => '1.1',
            'proposed_short_name' => 'My short name',
            'proposed_name' => 'My full text',
        ])->assertHasNoTableActionErrors();

        $code->refresh();
        expect($code->target_type)->toBe(ImportCodeTarget::PriorityAction)
            ->and($code->default_priority_action_id)->toBe($default->id)
            ->and($code->proposed_code)->toBe('1.1')
            ->and($code->proposed_short_name)->toBe('My short name')
            ->and($code->score_id)->toBeNull();
    });

    it('checks the format of the code', function () {
        $code = MappingFixtures::code($this->import, 'Some action');

        codesTable($this->import)->callTableAction('editCode', $code, [
            'target_type' => 'priority_action', 'proposed_code' => '9.9', 'proposed_short_name' => 'x',
        ])->assertHasTableActionErrors(['proposed_code']);
    });

    it('merges a code into another and lets it go when the other stops being an action', function () {
        $a = MappingFixtures::code($this->import, 'A', ['target_type' => ImportCodeTarget::PriorityAction, 'proposed_code' => '1.1', 'proposed_short_name' => 'A']);
        $b = MappingFixtures::code($this->import, 'B', ['target_type' => ImportCodeTarget::PriorityAction, 'proposed_code' => '1.2', 'proposed_short_name' => 'B']);

        codesTable($this->import)->callTableAction('editCode', $b, [
            'target_type' => 'priority_action', 'proposed_code' => '1.2', 'proposed_short_name' => 'B', 'merge_into_import_code_id' => $a->id,
        ])->assertHasNoTableActionErrors();
        expect($b->fresh()->merge_into_import_code_id)->toBe($a->id);

        codesTable($this->import)->callTableAction('editCode', $a, ['target_type' => 'ignore'])->assertHasNoTableActionErrors();
        expect($b->fresh()->merge_into_import_code_id)->toBeNull();
    });

    it('cannot be changed once the mapping is confirmed', function () {
        $code = MappingFixtures::code($this->import, 'A', ['target_type' => ImportCodeTarget::Ignore, 'match_status' => ImportMatchStatus::Matched]);
        $this->import->update(['mapping_confirmed_at' => now()]);

        codesTable($this->import)->assertTableActionHidden('editCode', $code);
    });
});

describe('the documents table', function () {
    it('changes the type and whether the document is imported', function () {
        $document = MappingFixtures::document($this->import, 'Doc');
        $type = DocumentType::first();

        livewire(DocumentsRelationManager::class, ['ownerRecord' => $this->import, 'pageClass' => ViewImport::class])
            ->callTableAction('editDocument', $document, ['include' => false, 'document_type_id' => $type->id])
            ->assertHasNoTableActionErrors();

        expect($document->fresh()->include)->toBeFalse()->and($document->fresh()->document_type_id)->toBe($type->id);
    });

    it('sets the type of several documents at once', function () {
        $docs = collect([MappingFixtures::document($this->import, 'One'), MappingFixtures::document($this->import, 'Two')]);
        $type = DocumentType::first();

        livewire(DocumentsRelationManager::class, ['ownerRecord' => $this->import, 'pageClass' => ViewImport::class])
            ->callTableBulkAction('setType', $docs, ['document_type_id' => $type->id]);

        expect($docs->every(fn ($d) => $d->fresh()->document_type_id === $type->id))->toBeTrue();
    });
});

describe('the documents table header actions', function () {
    it('leaves every document out, on every page, and then imports all that can be imported', function () {
        $docs = collect(range(1, 60))->map(fn ($n) => MappingFixtures::document($this->import, "Doc {$n}"));
        $broken = MappingFixtures::document($this->import, 'Broken', [], ['unsupported_reason' => 'Not a PDF']);
        $table = livewire(DocumentsRelationManager::class, ['ownerRecord' => $this->import, 'pageClass' => ViewImport::class]);

        $table->callTableAction('leaveAllOut');
        expect($this->import->documents()->where('include', true)->count())->toBe(0);

        $table->callTableAction('importAll');
        expect($this->import->documents()->where('include', true)->count())->toBe(60)->and($broken->fresh()->include)->toBeFalse();
    });

    it('is hidden once the mapping is confirmed', function () {
        $this->import->update(['mapping_confirmed_at' => now()]);

        livewire(DocumentsRelationManager::class, ['ownerRecord' => $this->import, 'pageClass' => ViewImport::class])
            ->assertTableActionHidden('leaveAllOut')->assertTableActionHidden('importAll');
    });
});

describe('the unused actions', function () {
    it('keeps and releases an action that no code uses', function () {
        $action = $this->assessment->priorityActions()->orderBy('id')->first();
        $table = livewire(PriorityActionsRelationManager::class, ['ownerRecord' => $this->import, 'pageClass' => ViewImport::class]);

        $table->callTableAction('keep', $action);
        expect($this->import->fresh()->kept_priority_action_ids)->toBe([$action->id]);

        $table->callTableAction('unkeep', $action);
        expect($this->import->fresh()->kept_priority_action_ids)->toBe([]);
    });

    it('does not offer to keep or remove an action that is in use', function () {
        $action = $this->assessment->priorityActions()->orderBy('id')->first();
        Extract::factory()->create()->priorityActions()->attach($action->id);

        livewire(PriorityActionsRelationManager::class, ['ownerRecord' => $this->import, 'pageClass' => ViewImport::class])
            ->assertTableActionHidden('keep', $action)
            ->assertTableActionHidden('unkeep', $action);
    });
});

describe('sorting', function () {
    it('sorts every column of the three tables', function () {
        MappingFixtures::code($this->import, 'A', ['target_type' => ImportCodeTarget::Ignore, 'match_status' => ImportMatchStatus::Matched]);
        MappingFixtures::document($this->import, 'Doc');
        $owner = ['ownerRecord' => $this->import, 'pageClass' => ViewImport::class];

        $codes = ['name', 'quotation_count', 'target_type', 'match_status', 'proposed_code', 'proposed_short_name', 'defaultPriorityAction.code', 'score.name', 'mergeInto.name', 'confirmed_at'];
        $documents = ['name', 'include', 'documentType.name', 'page_count', 'quotations_count', 'duplicateOf.name', 'unsupported_reason'];
        $actions = ['code', 'short_name', 'outcome'];

        foreach ([[CodesRelationManager::class, $codes], [DocumentsRelationManager::class, $documents], [PriorityActionsRelationManager::class, $actions]] as [$class, $columns]) {
            foreach ($columns as $column) {
                foreach (['asc', 'desc'] as $direction) {
                    livewire($class, $owner)->sortTable($column, $direction)->assertSuccessful();
                }
            }
        }
    });
});

describe('confirming', function () {
    it('shows the problems and changes nothing when the mapping cannot be confirmed', function () {
        MappingFixtures::code($this->import, 'Undecided', ['target_type' => ImportCodeTarget::Unmapped, 'match_status' => ImportMatchStatus::Unmapped]);
        $before = $this->assessment->priorityActions()->count();

        livewire(ViewImport::class, ['record' => $this->import->id])->callAction('confirmMapping');

        expect($this->import->fresh()->isMappingConfirmed())->toBeFalse()
            ->and($this->assessment->priorityActions()->count())->toBe($before);
    });

    it('confirms a mapping with nothing in the way', function () {
        MappingFixtures::code($this->import, 'Ignored', ['target_type' => ImportCodeTarget::Ignore, 'match_status' => ImportMatchStatus::Matched]);

        livewire(ViewImport::class, ['record' => $this->import->id])->callAction('confirmMapping')->assertNotified();

        expect($this->import->fresh()->isMappingConfirmed())->toBeTrue()
            ->and($this->import->fresh()->priority_action_snapshot)->not->toBeNull();
    });

    it('hides the confirm and propose buttons after confirmation', function () {
        $this->import->update(['mapping_confirmed_at' => now()]);

        livewire(ViewImport::class, ['record' => $this->import->id])
            ->assertActionHidden('confirmMapping')
            ->assertActionHidden('proposeAgain');
    });

    it('proposes the mapping again', function () {
        $code = MappingFixtures::code($this->import, 'Constraint', ['target_type' => ImportCodeTarget::Ignore, 'match_status' => ImportMatchStatus::Matched]);

        livewire(ViewImport::class, ['record' => $this->import->id])->callAction('proposeAgain');

        expect($code->fresh()->target_type)->toBe(ImportCodeTarget::Constraint);
    });
});
