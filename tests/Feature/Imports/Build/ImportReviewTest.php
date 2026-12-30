<?php

use App\Enums\ImportQuotationStatus;
use App\Enums\ImportStatus;
use App\Imports\Build\ImportBuilder;
use App\Imports\Build\ImportReviewer;
use App\Imports\Build\ImportRollback;
use App\Models\Assessment;
use App\Models\Extract;
use App\Models\ImportQuotation;
use App\Models\PriorityAction;
use App\Models\Score;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Tests\Support\BuildFixtures;

beforeEach(function () {
    BuildFixtures::fake();
    $this->s = BuildFixtures::scenario();
    $this->import = $this->s['import'];
    $this->text = 'The Government shall promote agroecological practices';
    // blocked: a score and no priority action
    $this->blocked = BuildFixtures::quotation($this->s['document'], [$this->s['score']], $this->text);
    // built, with an extract: page two text is on the page, but the quotation text is a loose match so its anchor is weak
    $this->weak = BuildFixtures::quotation($this->s['document'], [$this->s['action']], 'Farmers will receive some training on soil health each year, said the minister');
    // built cleanly
    $this->clean = BuildFixtures::quotation($this->s['document'], [$this->s['action']], 'Closing text of the second page.');
    app(ImportBuilder::class)->start($this->import->fresh(), $this->s['admin'], sync: true);
    $this->reviewer = app(ImportReviewer::class);
    $this->admin = $this->s['admin'];
});

it('leaves the blocked quotation without an extract and waiting', function () {
    expect($this->import->fresh()->status)->toBe(ImportStatus::AwaitingReview)
        ->and($this->blocked->fresh()->status)->toBe(ImportQuotationStatus::NeedsReview)
        ->and($this->blocked->fresh()->extract_id)->toBeNull()
        ->and(ImportReviewer::isBlocking($this->blocked->fresh()))->toBeTrue();
});

it('creates the extract of a blocked quotation from the anchor kept at build time', function () {
    $actionId = $this->import->assessment->priorityActions()->orderBy('id')->first()->id;
    $scoreId = Score::where('score', 4)->first()->id;
    $before = $this->blocked->fresh();

    $this->reviewer->resolve($before, [$actionId => $scoreId], $this->admin);

    $quotation = $this->blocked->fresh();
    $extract = Extract::findOrFail($quotation->extract_id);
    expect($quotation->status)->toBe(ImportQuotationStatus::Resolved)
        ->and($extract->import_quotation_id)->toBe($quotation->id)
        ->and($extract->start_offset)->toBe($before->anchor_start_offset)
        ->and($extract->end_offset)->toBe($before->anchor_end_offset)
        ->and($extract->automatic)->toBeFalse()
        ->and($extract->verified)->toBeTrue()
        ->and($extract->priorityActions()->first()->pivot->score_id)->toBe($scoreId);
});

it('gives each priority action its own score', function () {
    $actions = $this->import->assessment->priorityActions()->orderBy('id')->limit(2)->pluck('id');
    $four = Score::where('score', 4)->first()->id;
    $two = Score::where('score', 2)->first()->id;

    $this->reviewer->resolve($this->blocked->fresh(), [$actions[0] => $four, $actions[1] => $two], $this->admin);

    $pivots = Extract::findOrFail($this->blocked->fresh()->extract_id)->priorityActions()->get()->mapWithKeys(fn ($a) => [$a->id => $a->pivot->score_id]);
    expect($pivots->all())->toBe([$actions[0] => $four, $actions[1] => $two]);
});

it('does not take a priority action of another assessment', function () {
    $other = PriorityAction::where('assessment_id', '!=', $this->import->assessment_id)->first()
        ?? PriorityAction::factory()->create(['assessment_id' => Assessment::factory()->create()->id]);

    expect(fn () => $this->reviewer->resolve($this->blocked->fresh(), [$other->id => null], $this->admin))->toThrow(InvalidArgumentException::class);
    expect($this->blocked->fresh()->extract_id)->toBeNull();
});

it('needs at least one priority action', function () {
    expect(fn () => $this->reviewer->resolve($this->blocked->fresh(), [], $this->admin))->toThrow(InvalidArgumentException::class);
});

it('does not create a second extract when resolved twice', function () {
    $actionId = $this->import->assessment->priorityActions()->orderBy('id')->first()->id;
    $this->reviewer->resolve($this->blocked->fresh(), [$actionId => null], $this->admin);

    expect(fn () => $this->reviewer->resolve($this->blocked->fresh(), [$actionId => null], $this->admin))->toThrow(LogicException::class);
    expect(Extract::where('import_quotation_id', $this->blocked->id)->count())->toBe(1);
});

it('skips a blocked quotation without creating anything', function () {
    $this->reviewer->skip($this->blocked->fresh(), $this->admin);

    expect($this->blocked->fresh()->status)->toBe(ImportQuotationStatus::Skipped)
        ->and(Extract::where('import_quotation_id', $this->blocked->id)->exists())->toBeFalse();
});

it('accepts an extract and removes another', function () {
    $quotation = $this->weak->fresh();
    $quotation->forceFill(['status' => ImportQuotationStatus::NeedsReview, 'flags' => ['anchor_approximate']])->save();
    $withExtract = $this->clean->fresh();
    $withExtract->forceFill(['status' => ImportQuotationStatus::NeedsReview, 'flags' => ['anchor_page_only']])->save();

    $this->reviewer->accept($quotation, $this->admin);
    expect($quotation->fresh()->status)->toBe(ImportQuotationStatus::Resolved)->and($quotation->fresh()->extract_id)->not->toBeNull();

    $extractId = $withExtract->extract_id;
    $this->reviewer->skip($withExtract, $this->admin);
    expect($withExtract->fresh()->status)->toBe(ImportQuotationStatus::Skipped)
        ->and($withExtract->fresh()->extract_id)->toBeNull()
        ->and(Extract::withTrashed()->find($extractId))->toBeNull()
        ->and(DB::table('extract_priority_action')->where('extract_id', $extractId)->exists())->toBeFalse();
});

it('accepts everything that only waits for a look, and nothing that needs a decision', function () {
    ImportQuotation::whereIn('id', [$this->weak->id, $this->clean->id])->update(['status' => 'needs_review', 'flags' => json_encode(['anchor_page_only'])]);

    expect($this->reviewer->acceptAll($this->import->fresh(), $this->admin))->toBe(2)
        ->and($this->blocked->fresh()->status)->toBe(ImportQuotationStatus::NeedsReview);
});

it('cannot be completed while a quotation needs a decision', function () {
    expect(fn () => $this->reviewer->complete($this->import->fresh(), $this->admin))->toThrow(LogicException::class, 'still need a decision');
    expect($this->import->fresh()->status)->toBe(ImportStatus::AwaitingReview);
});

it('completes once the blocked quotations are resolved or skipped, even with open highlight flags', function () {
    ImportQuotation::whereKey($this->weak->id)->update(['status' => 'needs_review', 'flags' => json_encode(['anchor_approximate'])]);
    $this->reviewer->skip($this->blocked->fresh(), $this->admin);

    $this->reviewer->complete($this->import->fresh(), $this->admin);

    expect($this->import->fresh()->status)->toBe(ImportStatus::Completed)->and($this->import->fresh()->completed_at)->not->toBeNull();
});

it('rolls back an extract that was created in the review', function () {
    $actionId = $this->import->assessment->priorityActions()->orderBy('id')->first()->id;
    $this->reviewer->resolve($this->blocked->fresh(), [$actionId => null], $this->admin);

    app(ImportRollback::class)->rollback($this->import->fresh(), $this->admin);

    expect(Extract::count())->toBe(0);
});

it('is not for someone who is not a member of the assessment', function () {
    $stranger = User::factory()->create();
    $actionId = $this->import->assessment->priorityActions()->orderBy('id')->first()->id;

    expect(fn () => $this->reviewer->resolve($this->blocked->fresh(), [$actionId => null], $stranger))->toThrow(AuthorizationException::class)
        ->and(fn () => $this->reviewer->skip($this->blocked->fresh(), $stranger))->toThrow(AuthorizationException::class)
        ->and(fn () => $this->reviewer->accept($this->weak->fresh(), $stranger))->toThrow(AuthorizationException::class)
        ->and(fn () => $this->reviewer->acceptAll($this->import->fresh(), $stranger))->toThrow(AuthorizationException::class)
        ->and(fn () => $this->reviewer->complete($this->import->fresh(), $stranger))->toThrow(AuthorizationException::class)
        ->and(Extract::count())->toBe(2);
});

it('lets a member who is not an admin review, but not complete the import', function () {
    $member = User::factory()->create();
    $this->import->assessment->members()->attach($member->id);
    $actionId = $this->import->assessment->priorityActions()->orderBy('id')->first()->id;

    $this->reviewer->resolve($this->blocked->fresh(), [$actionId => null], $member);
    $this->reviewer->acceptAll($this->import->fresh(), $member);

    expect($this->blocked->fresh()->extract_id)->not->toBeNull()
        ->and($this->import->quotations()->where('status', 'needs_review')->count())->toBe(0)
        ->and(fn () => $this->reviewer->complete($this->import->fresh(), $member))->toThrow(AuthorizationException::class)
        ->and($this->import->fresh()->status)->toBe(ImportStatus::AwaitingReview);
});

it('refuses review work when the import is not waiting for review', function () {
    $this->import->update(['status' => ImportStatus::Building]);

    expect(fn () => $this->reviewer->skip($this->blocked->fresh(), $this->admin))->toThrow(LogicException::class);
});
