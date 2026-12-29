<?php

use App\Enums\ImportQuotationStatus;
use App\Enums\ImportStatus;
use App\Filament\App\Clusters\Setup\Pages\TeamMembers;
use App\Filament\App\Clusters\Setup\Resources\PriorityActions\PriorityActionResource;
use App\Filament\App\Clusters\Setup\Resources\SearchTerms\SearchTermResource;
use App\Filament\App\Clusters\Setup\SetupCluster;
use App\Filament\App\Resources\Imports\ImportResource;
use App\Filament\App\Resources\Imports\Pages\ListImports;
use App\Filament\App\Resources\Imports\Pages\ViewImport;
use App\Filament\App\Resources\Imports\RelationManagers\ReviewQueueRelationManager;
use App\Imports\Build\ImportBuilder;
use App\Models\Import;
use App\Models\Score;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Tests\Support\BuildFixtures;

beforeEach(function () {
    BuildFixtures::fake();
    $this->s = BuildFixtures::scenario();
    $this->import = $this->s['import'];
    $this->blocked = BuildFixtures::quotation($this->s['document'], [$this->s['score']], 'The Government shall promote agroecological practices');
    $this->open = BuildFixtures::quotation($this->s['document'], [$this->s['action']], 'Closing text of the second page.');
    app(ImportBuilder::class)->start($this->import->fresh(), $this->s['admin'], sync: true);
    $this->open->fresh()->forceFill(['status' => ImportQuotationStatus::NeedsReview, 'flags' => ['anchor_approximate']])->save();
    $this->actingAs($this->s['admin']);
    Filament::setCurrentPanel(Filament::getPanel('app'));
    Filament::setTenant($this->import->assessment);
});

function queue()
{
    return livewire(ReviewQueueRelationManager::class, ['ownerRecord' => test()->import->fresh(), 'pageClass' => ViewImport::class]);
}

it('lists the quotations that need review', function () {
    queue()->assertCanSeeTableRecords([$this->blocked, $this->open])->assertSee('no_priority_action');
});

it('pairs priority actions with scores and creates the extract', function () {
    $actionId = $this->import->assessment->priorityActions()->orderBy('id')->first()->id;

    queue()->callAction(TestAction::make('resolve')->table($this->blocked), ['pairs' => [['priority_action_id' => $actionId, 'score_id' => Score::where('score', 4)->first()->id]]])->assertNotified();

    expect($this->blocked->fresh()->extract_id)->not->toBeNull()
        ->and($this->blocked->fresh()->status)->toBe(ImportQuotationStatus::Resolved);
});

it('shows the pairing action only for a quotation without an extract', function () {
    queue()->assertActionVisible(TestAction::make('resolve')->table($this->blocked))
        ->assertActionHidden(TestAction::make('resolve')->table($this->open))
        ->assertActionVisible(TestAction::make('accept')->table($this->open))
        ->assertActionHidden(TestAction::make('accept')->table($this->blocked));
});

it('accepts, skips and removes from the table', function () {
    queue()->callAction(TestAction::make('accept')->table($this->open))->assertNotified();
    expect($this->open->fresh()->status)->toBe(ImportQuotationStatus::Resolved);

    queue()->callAction(TestAction::make('skip')->table($this->blocked))->assertNotified();
    expect($this->blocked->fresh()->status)->toBe(ImportQuotationStatus::Skipped);
});

it('completes the import from the page once nothing needs a decision', function () {
    livewire(ViewImport::class, ['record' => $this->import->id])->callAction('complete')->assertNotified();
    expect($this->import->fresh()->status)->toBe(ImportStatus::AwaitingReview); // the blocked quotation is still open

    queue()->callAction(TestAction::make('skip')->table($this->blocked));
    livewire(ViewImport::class, ['record' => $this->import->id])->callAction('complete');
    expect($this->import->fresh()->status)->toBe(ImportStatus::Completed);
});

it('is hidden from someone who is not a member of the assessment', function () {
    $this->actingAs(User::factory()->create());

    expect(ReviewQueueRelationManager::canViewForRecord($this->import->fresh(), ViewImport::class))->toBeFalse();
});

it('lets a member who is not an admin work through the queue', function () {
    $member = User::factory()->create();
    $this->import->assessment->members()->attach($member->id);
    $this->actingAs($member);
    $action = $this->import->assessment->priorityActions()->orderBy('id')->first();

    expect(ReviewQueueRelationManager::canViewForRecord($this->import->fresh(), ViewImport::class))->toBeTrue();
    queue()->assertCanSeeTableRecords([$this->blocked, $this->open])
        ->callTableAction('resolve', $this->blocked, ['pairs' => [['priority_action_id' => $action->id, 'score_id' => null]]])
        ->assertNotified('The extract was created');
    queue()->callTableAction('accept', $this->open)->assertNotified('Accepted');

    expect($this->blocked->fresh()->extract_id)->not->toBeNull()
        ->and($this->open->fresh()->status)->toBe(ImportQuotationStatus::Resolved);
});

it('shows the import page to a member who is not an admin, without the actions that are for admins', function () {
    $member = User::factory()->create();
    $this->import->assessment->members()->attach($member->id);
    $this->actingAs($member);

    livewire(ListImports::class)->assertSuccessful()->assertCanSeeTableRecords([$this->import])->assertActionHidden('upload');
    livewire(ViewImport::class, ['record' => $this->import->id])
        ->assertSuccessful()
        ->assertSee('An admin of the assessment then completes the import.')
        ->assertActionHidden('complete')
        ->assertActionHidden('rollBack')
        ->assertActionHidden('retryFailed');
    expect($this->import->fresh()->status)->toBe(ImportStatus::AwaitingReview);
});

it('is not shown before the build, but stays when the status changes under it', function () {
    $this->import->refresh(); // the build changed it in the database
    $this->import->update(['status' => ImportStatus::AwaitingMapping]);
    expect(ReviewQueueRelationManager::canViewForRecord($this->import->fresh(), ViewImport::class))->toBeFalse();

    // Filament answers 403 to a table on the page when this turns false, e.g. after a roll back or a retry.
    foreach ([ImportStatus::Building, ImportStatus::AwaitingReview, ImportStatus::Completed, ImportStatus::RolledBack, ImportStatus::Failed] as $status) {
        $this->import->update(['status' => $status]);
        expect(ReviewQueueRelationManager::canViewForRecord($this->import->fresh(), ViewImport::class))->toBeTrue($status->value);
    }
});

it('has an upload action on the list of imports for an admin, whose window uses the upload routes', function () {
    livewire(ListImports::class)->assertActionVisible('upload');

    $html = view('filament.imports.upload', ['assessmentId' => $this->import->assessment_id])->render();
    expect($html)->toContain('Choose an Atlas.ti project file')->toContain(route('import-uploads.begin'))->toContain((string) $this->import->assessment_id);
});

it('tells the user the file is being read and reloads when it has been read', function () {
    $this->import->refresh();
    $this->import->update(['status' => ImportStatus::Uploaded]);

    $page = livewire(ViewImport::class, ['record' => $this->import->id])
        ->assertSee('being read in the background')
        ->assertSee('checkProgress')
        ->call('checkProgress')
        ->assertNoRedirect();

    Import::whereKey($this->import->id)->update(['status' => ImportStatus::AwaitingMapping]);
    $page->call('checkProgress')->assertRedirect(ImportResource::getUrl('view', ['record' => $this->import]))->assertNotified();
});

it('reloads the page with a message when the build is finished', function () {
    $this->import->refresh();
    Import::whereKey($this->import->id)->update(['status' => ImportStatus::Building]);

    $page = livewire(ViewImport::class, ['record' => $this->import->id])->assertSee('being built in the background')->call('checkProgress')->assertNoRedirect();

    Import::whereKey($this->import->id)->update(['status' => ImportStatus::AwaitingReview]);
    $page->call('checkProgress')->assertRedirect()->assertNotified('The build is finished. Review the quotations next.');
});

it('points to the review queue when the build is finished', function () {
    livewire(ViewImport::class, ['record' => $this->import->id])->assertSee('Go through the Review queue')->assertDontSee('being built in the background');
});

it('lists the coded quotations that could not be read, by document', function () {
    $this->import->update(['report' => ['quotations' => [
        'unsupported_count' => 3,
        'unsupported' => [
            ['ref' => '5:1', 'document' => 'D 5', 'document_name' => 'Minutes.docx', 'reason' => 'the quotation has no PDF text position'],
            ['ref' => '5:2', 'document' => 'D 5', 'document_name' => 'Minutes.docx', 'reason' => 'the quotation has no PDF text position'],
            ['ref' => '7:4', 'document' => 'D 7', 'reason' => 'the quotation text is empty'],
        ],
    ]]]);

    livewire(ViewImport::class, ['record' => $this->import->id])
        ->assertSee('3 coded quotations could not be read.')
        ->assertSee('Minutes.docx: 2 quotations, the quotation has no PDF text position')
        ->assertSee('D 7: 1 quotation, the quotation text is empty');
});

it('says nothing about unreadable quotations when every one was read', function () {
    $this->import->update(['report' => ['quotations' => ['unsupported_count' => 0, 'unsupported' => []]]]);

    livewire(ViewImport::class, ['record' => $this->import->id])->assertDontSee('could not be read');
});

it('shows why a file could not be read', function () {
    $this->import->refresh();
    $this->import->update(['status' => ImportStatus::Failed, 'error' => 'The file is not an Atlas.ti project.']);

    livewire(ViewImport::class, ['record' => $this->import->id])->assertSee('The file is not an Atlas.ti project.')->assertDontSee('being read in the background');
});

it('has Imports as the last item of the Setup sidebar, for members of the assessment only', function () {
    $siblings = collect([PriorityActionResource::class, TeamMembers::class, SearchTermResource::class])->map(fn (string $c): ?int => $c::getNavigationSort());

    expect(ImportResource::getCluster())->toBe(SetupCluster::class)
        ->and(ImportResource::getNavigationSort())->toBeGreaterThan($siblings->filter()->max())
        ->and(ImportResource::getNavigationItems())->not->toBeEmpty()
        ->and(ImportResource::getUrl('index'))->toContain('/setup/imports');

    $this->actingAs(User::factory()->create());
    expect(ImportResource::canViewAny())->toBeFalse();
});

it('shows the name of the assessment on the list and on the import page', function () {
    $name = $this->import->assessment->getFilamentName();

    livewire(ListImports::class)->assertSee('Assessment: '.$name);
    livewire(ViewImport::class, ['record' => $this->import->id])->assertSee('Assessment: '.$name);
    $list = livewire(ListImports::class)->mountAction('upload');
    expect($list->instance()->getMountedAction()->getModalHeading())->toBe('Upload a project file to '.$name);
});
