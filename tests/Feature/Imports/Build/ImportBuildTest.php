<?php

use App\Enums\ImportQuotationStatus;
use App\Enums\ImportStatus;
use App\Imports\Build\DocumentBuilder;
use App\Imports\Build\ImportBuilder;
use App\Imports\Build\PageContentReader;
use App\Jobs\BuildImportDocumentJob;
use App\Jobs\PolicyDocumentAutoSearch;
use App\Jobs\PolicyDocumentExtractContent;
use App\Models\Extract;
use App\Models\Import;
use App\Models\PolicyDocument;
use App\Models\Score;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Bus;
use Tests\Support\BuildFixtures;
use Tests\Support\MappingFixtures;

beforeEach(function () {
    BuildFixtures::fake();
    $this->s = BuildFixtures::scenario();
});

function build(bool $retry = false): int
{
    $builder = app(ImportBuilder::class);
    $import = test()->s['import']->fresh();

    return $retry ? $builder->retryFailed($import, test()->s['admin'], sync: true) : $builder->start($import, test()->s['admin'], sync: true);
}

/** The extract of a staged quotation, or null. */
function extractOf($quotation): ?Extract
{
    return Extract::where('import_quotation_id', $quotation->id)->first();
}

describe('pairing the codes of a quotation', function () {
    it('puts the score on the one priority action', function () {
        $q = BuildFixtures::quotation($this->s['document'], [$this->s['action'], $this->s['score']], 'The Government shall promote agroecological practices');
        build();

        $extract = extractOf($q);
        expect($extract)->not->toBeNull()
            ->and($extract->priorityActions->pluck('pivot.score_id', 'id')->all())->toBe([$this->s['action']->priority_action_id => Score::where('score', 4)->first()->id]);
    });

    it('puts the same score on every priority action', function () {
        $q = BuildFixtures::quotation($this->s['document'], [$this->s['action'], $this->s['action2'], $this->s['score']], 'The Government shall promote agroecological practices');
        build();

        $extract = extractOf($q);
        expect($extract->priorityActions)->toHaveCount(2)
            ->and($extract->priorityActions->pluck('pivot.score_id')->unique()->all())->toBe([Score::where('score', 4)->first()->id]);
    });

    it('creates an extract with no score when the quotation has only priority actions', function () {
        $q = BuildFixtures::quotation($this->s['document'], [$this->s['action']], 'The Government shall promote agroecological practices');
        build();

        expect(extractOf($q)->priorityActions->first()->pivot->score_id)->toBeNull();
    });

    it('treats two codes that map to the same score as one score', function () {
        $sub = MappingFixtures::code($this->s['import'], 'APIIS 4.2_Aligned', ['target_type' => $this->s['score']->target_type, 'score_id' => $this->s['score']->score_id]);
        $q = BuildFixtures::quotation($this->s['document'], [$this->s['action'], $this->s['score'], $sub], 'The Government shall promote agroecological practices');
        build();

        expect(extractOf($q))->not->toBeNull();
    });

    it('holds a quotation with two different scores for review and creates no extract', function () {
        $other = MappingFixtures::code($this->s['import'], 'APIIS 2_Partly', ['target_type' => $this->s['score']->target_type, 'score_id' => Score::where('score', 2)->first()->id]);
        $q = BuildFixtures::quotation($this->s['document'], [$this->s['action'], $this->s['score'], $other], 'The Government shall promote agroecological practices');
        build();

        $q->refresh();
        expect(extractOf($q))->toBeNull()
            ->and($q->status)->toBe(ImportQuotationStatus::NeedsReview)
            ->and($q->flags)->toContain('score_conflict')
            ->and($q->anchor_tier)->toBe('exact');
    });

    it('holds a quotation with a score and Constraint', function () {
        $q = BuildFixtures::quotation($this->s['document'], [$this->s['action'], $this->s['score'], $this->s['constraint']], 'The Government shall promote agroecological practices');
        build();

        expect($q->fresh()->flags)->toContain('score_and_constraint')->and(extractOf($q))->toBeNull();
    });

    it('holds a quotation with a score and no priority action', function () {
        $q = BuildFixtures::quotation($this->s['document'], [$this->s['score']], 'The Government shall promote agroecological practices');
        build();

        expect($q->fresh()->flags)->toContain('no_priority_action')->and(extractOf($q))->toBeNull();
    });

    it('puts Constraint on the priority action as its score', function () {
        $q = BuildFixtures::quotation($this->s['document'], [$this->s['action'], $this->s['constraint']], 'The Government shall promote agroecological practices');
        build();

        expect(extractOf($q)->priorityActions->first()->pivot->score_id)->toBe($this->s['constraint']->score_id);
    });

    it('skips a quotation coded only with ignored codes, and one with empty text', function () {
        $ignored = BuildFixtures::quotation($this->s['document'], [$this->s['ignored']], 'The Government shall promote agroecological practices');
        $empty = BuildFixtures::quotation($this->s['document'], [$this->s['action']], "  \r\n ");
        build();

        expect($ignored->fresh()->status)->toBe(ImportQuotationStatus::Skipped)->and($ignored->fresh()->flags)->toBe(['only_ignored_codes'])
            ->and($empty->fresh()->status)->toBe(ImportQuotationStatus::Skipped)->and($empty->fresh()->flags)->toBe(['empty_text'])
            ->and(Extract::count())->toBe(0);
    });
});

describe('the extract', function () {
    it('is human-coded and has the anchored offsets', function () {
        $q = BuildFixtures::quotation($this->s['document'], [$this->s['action']], 'The Government shall promote agroecological practices, including crop rotation');
        build();

        $extract = extractOf($q);
        expect($extract->automatic)->toBeFalse()->and($extract->verified)->toBeTrue()
            ->and($extract->page_number)->toBe(1)->and($extract->end_page_number)->toBeNull()
            ->and($extract->extract)->toBe('The Government shall promote agroecological practices, including crop rotation')
            ->and(mb_substr(BuildFixtures::PAGE_ONE, $extract->start_offset, $extract->end_offset - $extract->start_offset))->toStartWith('The Government')
            ->and($q->fresh()->status)->toBe(ImportQuotationStatus::Built)->and($q->fresh()->extract_id)->toBe($extract->id)
            ->and($q->fresh()->flags)->toBeNull();
    });

    it('spans pages when the quotation does', function () {
        $q = BuildFixtures::quotation($this->s['document'], [$this->s['action']], 'ignored: cut from the page texts', [
            'start_page' => 1, 'end_page' => 2,
            'start_index' => mb_strpos(BuildFixtures::PAGE_ONE, 'Other text') + 1,
            'end_index' => mb_strlen('Farmers will receive training on soil health every year.'),
        ]);
        build();

        $extract = extractOf($q);
        expect($extract->page_number)->toBe(1)->and($extract->end_page_number)->toBe(2)
            ->and(mb_substr(BuildFixtures::PAGE_ONE, $extract->start_offset))->toStartWith('Other text')
            ->and(mb_substr(BuildFixtures::PAGE_TWO, 0, $extract->end_offset))->toEndWith('every year');
    });

    it('is created and flagged when the position is only approximate or the page is not found', function () {
        $q = BuildFixtures::quotation($this->s['document'], [$this->s['action']], 'A sentence that the platform page does not contain at all, written differently.');
        build();

        $q->refresh();
        expect(extractOf($q))->not->toBeNull()
            ->and($q->anchor_tier)->toBe('page_only')->and($q->flags)->toContain('anchor_page_only')
            ->and($q->status)->toBe(ImportQuotationStatus::NeedsReview)
            ->and([extractOf($q)->start_offset, extractOf($q)->end_offset])->toBe([0, 0]);
    });

    it('is not created twice when the build runs again', function () {
        BuildFixtures::quotation($this->s['document'], [$this->s['action']], 'The Government shall promote agroecological practices');
        build();
        $this->s['import']->documents()->update(['build_status' => 'pending']);
        $this->s['import']->quotations()->update(['status' => ImportQuotationStatus::Pending]);
        app(DocumentBuilder::class)->build($this->s['document']->fresh());

        expect(Extract::count())->toBe(1);
    });
});

describe('building the import', function () {
    it('creates the policy document with its PDF and pages and moves the import to review', function () {
        BuildFixtures::quotation($this->s['document'], [$this->s['action']], 'The Government shall promote agroecological practices');

        expect(build())->toBe(1);

        $import = $this->s['import']->fresh();
        $document = $this->s['document']->fresh();
        $policy = PolicyDocument::findOrFail($document->policy_document_id);
        expect($import->status)->toBe(ImportStatus::AwaitingReview)->and($import->built_at)->not->toBeNull()->and($import->build_started_at)->not->toBeNull()
            ->and($document->build_status)->toBe('built')
            ->and($policy->import_id)->toBe($import->id)->and($policy->assessment_id)->toBe($import->assessment_id)
            ->and($policy->name)->toBe('KEN_Test Act_2012')->and($policy->short_title)->toBe('Test Act')->and((int) $policy->year)->toBe(2012)
            ->and($policy->getFirstMedia('policy-documents'))->not->toBeNull()
            ->and($policy->pages()->count())->toBe(2);
    });

    it('does not start the extraction job or the automatic search of the upload listener', function () {
        // Only these two are faked, so the build jobs still run in this process.
        Bus::fake([PolicyDocumentExtractContent::class, PolicyDocumentAutoSearch::class]);
        BuildFixtures::quotation($this->s['document'], [$this->s['action']], 'The Government shall promote agroecological practices');

        build();

        expect(PolicyDocument::count())->toBe(1);
        Bus::assertNotDispatched(PolicyDocumentExtractContent::class);
        Bus::assertNotDispatched(PolicyDocumentAutoSearch::class);
    });

    it('builds only the documents that are included and supported', function () {
        MappingFixtures::document($this->s['import'], 'Left out', [], ['include' => false]);
        MappingFixtures::document($this->s['import'], 'Broken', [], ['include' => true, 'unsupported_reason' => 'Not a PDF']);

        expect(build())->toBe(1)->and(PolicyDocument::count())->toBe(1);
    });

    it('queues one job for each document', function () {
        Bus::fake();
        MappingFixtures::document($this->s['import'], 'Second', [], ['include' => true]);

        app(ImportBuilder::class)->start($this->s['import']->fresh(), $this->s['admin']);

        Bus::assertDispatchedTimes(BuildImportDocumentJob::class, 2);
        expect($this->s['import']->fresh()->status)->toBe(ImportStatus::Building)
            ->and($this->s['import']->documents()->where('build_status', 'pending')->count())->toBe(2);
    });

    it('moves to review only when the last document is done', function () {
        Bus::fake();
        $second = MappingFixtures::document($this->s['import'], 'Second', [], ['include' => true]);
        app(ImportBuilder::class)->start($this->s['import']->fresh(), $this->s['admin']);

        $this->s['document']->update(['build_status' => 'built']);
        app(ImportBuilder::class)->documentFinished($this->s['import']->id);
        expect($this->s['import']->fresh()->status)->toBe(ImportStatus::Building);

        $second->update(['build_status' => 'built']);
        app(ImportBuilder::class)->documentFinished($this->s['import']->id);
        expect($this->s['import']->fresh()->status)->toBe(ImportStatus::AwaitingReview);
    });

    it('records a document that fails and goes on with the others, then retries it', function () {
        BuildFixtures::quotation($this->s['document'], [$this->s['action']], 'The Government shall promote agroecological practices');
        $bad = MappingFixtures::document($this->s['import'], 'FAILING document', [], ['include' => true, 'page_count' => 2]);

        expect(build())->toBe(2);

        $import = $this->s['import']->fresh();
        expect($import->status)->toBe(ImportStatus::AwaitingReview)
            ->and($this->s['document']->fresh()->build_status)->toBe('built')
            ->and($bad->fresh()->build_status)->toBe('failed')->and($bad->fresh()->build_error)->toContain('extraction failed');

        // Fixed (the fake no longer fails for this name): retry builds only the failed document.
        $bad->update(['name' => 'Fixed document']);
        PolicyDocument::where('import_id', $import->id)->where('name', 'FAILING document')->each(fn ($d) => $d->clearMediaCollection('policy-documents'));
        $bad->update(['policy_document_id' => null]);
        PolicyDocument::where('name', 'FAILING document')->delete();

        expect(build(retry: true))->toBe(1)
            ->and($bad->fresh()->build_status)->toBe('built')
            ->and($this->s['import']->fresh()->status)->toBe(ImportStatus::AwaitingReview);
    });

    it('stops a job that starts after the import was rolled back', function () {
        $this->s['import']->update(['status' => ImportStatus::RolledBack]);

        app(DocumentBuilder::class)->build($this->s['document']->fresh());

        expect(PolicyDocument::count())->toBe(0);
    });
});

describe('quotations of documents that are not built', function () {
    it('are skipped, so nothing is left waiting', function () {
        $left = MappingFixtures::document($this->s['import'], 'Left out', [], ['include' => false]);
        $q = BuildFixtures::quotation($left, [$this->s['action']], 'Some text');
        $own = BuildFixtures::quotation($this->s['document'], [$this->s['action']], 'The Government shall promote agroecological practices');

        build();

        expect($q->fresh()->status)->toBe(ImportQuotationStatus::Skipped)->and($q->fresh()->flags)->toBe(['document_not_imported'])
            ->and($own->fresh()->status)->toBe(ImportQuotationStatus::Built)
            ->and($this->s['import']->quotations()->where('status', 'pending')->count())->toBe(0);
    });
});

describe('who can build', function () {
    it('needs an admin of the assessment', function () {
        $member = User::factory()->create();
        $this->s['import']->assessment->members()->attach($member->id);

        expect(fn () => app(ImportBuilder::class)->start($this->s['import']->fresh(), $member, sync: true))->toThrow(AuthorizationException::class);
    });

    it('needs a confirmed mapping and an import that waits to be built', function () {
        $this->s['import']->update(['mapping_confirmed_at' => null]);
        expect(fn () => app(ImportBuilder::class)->start($this->s['import']->fresh(), $this->s['admin'], sync: true))->toThrow(LogicException::class);

        $this->s['import']->update(['mapping_confirmed_at' => now(), 'status' => ImportStatus::Building]);
        expect(fn () => app(ImportBuilder::class)->start($this->s['import']->fresh(), $this->s['admin'], sync: true))->toThrow(LogicException::class);
    });

    it('cannot retry when nothing failed', function () {
        build();

        expect(fn () => build(retry: true))->toThrow(LogicException::class);
    });
});

describe('an import that is rolled back while a document is being built', function () {
    it('leaves nothing behind', function () {
        BuildFixtures::quotation($this->s['document'], [$this->s['action']], 'The Government shall promote agroecological practices');
        // The page extraction of the fake reader rolls the import back, as if someone pressed the button during the long step.
        app()->instance(PageContentReader::class, new class extends PageContentReader
        {
            public function read(string $path): array
            {
                Import::query()->update(['status' => ImportStatus::RolledBack]);

                return [['page' => 1, 'text' => BuildFixtures::PAGE_ONE, 'page_type' => 'body']];
            }
        });

        build();

        expect(PolicyDocument::count())->toBe(0)->and(Extract::count())->toBe(0)
            ->and($this->s['import']->fresh()->status)->toBe(ImportStatus::RolledBack);
    });
});

it('does not start when the project file is gone from the server, and says what to do', function () {
    $s = BuildFixtures::scenario();
    unlink($s['import']->stored_path);

    expect(fn () => app(ImportBuilder::class)->start($s['import']->fresh(), $s['admin'], sync: true))->toThrow(LogicException::class, 'upload the file again');
    expect($s['import']->fresh()->status)->toBe(ImportStatus::AwaitingMapping);
});
