<?php

use App\Enums\ImportStatus;
use App\Filament\App\Resources\Imports\Pages\ViewImport;
use App\Filament\App\Resources\Imports\RelationManagers\DocumentsRelationManager;
use App\Jobs\BuildImportDocumentJob;
use App\Models\Extract;
use App\Models\ImportDocument;
use App\Models\PolicyDocument;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Bus;
use Tests\Support\BuildFixtures;

beforeEach(function () {
    BuildFixtures::fake();
    $this->s = BuildFixtures::scenario();
    $this->import = $this->s['import'];
    $this->actingAs($this->s['admin']);
    Filament::setCurrentPanel(Filament::getPanel('app'));
    Filament::setTenant($this->import->assessment);
});

it('starts the build from the import page', function () {
    Bus::fake();

    livewire(ViewImport::class, ['record' => $this->import->id])->assertActionVisible('startBuild')->callAction('startBuild')->assertNotified();

    Bus::assertDispatched(BuildImportDocumentJob::class);
    expect($this->import->fresh()->status)->toBe(ImportStatus::Building);
});

it('hides the start button until the mapping is confirmed, and while the import is building', function () {
    $this->import->update(['mapping_confirmed_at' => null]);
    livewire(ViewImport::class, ['record' => $this->import->id])->assertActionHidden('startBuild');

    $this->import->update(['mapping_confirmed_at' => now(), 'status' => ImportStatus::Building]);
    livewire(ViewImport::class, ['record' => $this->import->id])->assertActionHidden('startBuild');
});

it('shows the build progress and lets a failed document be retried', function () {
    BuildFixtures::quotation($this->s['document'], [$this->s['action']], 'The Government shall promote agroecological practices');
    $bad = ImportDocument::factory()->create(['import_id' => $this->import->id, 'name' => 'FAILING doc', 'include' => true, 'page_count' => 2]);
    livewire(ViewImport::class, ['record' => $this->import->id])->callAction('startBuild');
    // The jobs were queued on the sync driver of the test, so the build already ran.
    expect($this->import->fresh()->status)->toBe(ImportStatus::AwaitingReview);

    livewire(ViewImport::class, ['record' => $this->import->id])
        ->assertSee('documents built')
        ->assertActionVisible('retryFailed');
    livewire(DocumentsRelationManager::class, ['ownerRecord' => $this->import->fresh(), 'pageClass' => ViewImport::class])->assertSee('failed');
});

it('rolls the import back from the import page', function () {
    BuildFixtures::quotation($this->s['document'], [$this->s['action']], 'The Government shall promote agroecological practices');
    livewire(ViewImport::class, ['record' => $this->import->id])->callAction('startBuild');
    expect(Extract::count())->toBe(1);

    livewire(ViewImport::class, ['record' => $this->import->id])->callAction('rollBack')->assertNotified();

    expect($this->import->fresh()->status)->toBe(ImportStatus::RolledBack)->and(Extract::count())->toBe(0)->and(PolicyDocument::count())->toBe(0);
    livewire(ViewImport::class, ['record' => $this->import->id])->assertActionHidden('rollBack');
});

it('cancels an import before the mapping is confirmed, from the import page', function (ImportStatus $status) {
    $this->import->update(['status' => $status, 'mapping_confirmed_at' => null]);

    livewire(ViewImport::class, ['record' => $this->import->id])
        ->assertActionVisible('rollBack')
        ->assertActionHasLabel('rollBack', 'Cancel import')
        ->callAction('rollBack')
        ->assertNotified();

    expect($this->import->fresh()->status)->toBe(ImportStatus::RolledBack)->and($this->import->documents()->count())->toBe(0);
})->with([ImportStatus::Uploaded, ImportStatus::Parsing, ImportStatus::AwaitingMapping]);

it('has nothing to cancel on an import that failed before it changed anything', function () {
    $this->import->update(['status' => ImportStatus::Failed, 'mapping_confirmed_at' => null]);

    livewire(ViewImport::class, ['record' => $this->import->id])->assertActionHidden('rollBack');
});

it('does not show the build and roll back actions to a member who is not an admin', function () {
    $member = User::factory()->create();
    $this->import->assessment->members()->attach($member->id);
    $this->actingAs($member);

    livewire(ViewImport::class, ['record' => $this->import->id])
        ->assertSuccessful()
        ->assertActionHidden('startBuild')
        ->assertActionHidden('rollBack')
        ->assertActionHidden('confirmMapping')
        ->assertActionHidden('proposeAgain');
});

it('does not show the import page to someone who is not a member of the assessment', function () {
    $this->actingAs(User::factory()->create());

    livewire(ViewImport::class, ['record' => $this->import->id])->assertForbidden();
});

it('asks for itself again every 5 seconds only while the build runs', function () {
    $this->import->update(['status' => ImportStatus::Building]);
    livewire(ViewImport::class, ['record' => $this->import->id])->assertSeeHtml('wire:poll.10s');

    $this->import->update(['status' => ImportStatus::AwaitingReview]);
    livewire(ViewImport::class, ['record' => $this->import->id])->assertDontSeeHtml('wire:poll.10s');
});
