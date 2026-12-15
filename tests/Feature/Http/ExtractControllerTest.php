<?php

use App\Models\Assessment;
use App\Models\Extract;
use App\Models\PolicyDocument;
use App\Models\PolicyDocumentPage;
use App\Models\PriorityAction;
use App\Models\Score;
use App\Models\User;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->assessment = Assessment::factory()->create();
    $this->assessment->members()->attach($this->user->id);
    $this->document = PolicyDocument::factory()->create(['assessment_id' => $this->assessment->id]);
});

describe('POST /extracts', function () {

    it('creates an extract with valid data', function () {
        $this->actingAs($this->user)
            ->postJson('/extracts', [
                'policy_document_id' => $this->document->id,
                'page_number' => 1,
                'extract' => 'Some important text extracted from the policy.',
                'start_offset' => 0,
                'end_offset' => 50,
                'color' => 'yellow',
            ])
            ->assertCreated()
            ->assertJsonFragment([
                'policy_document_id' => $this->document->id,
                'extract' => 'Some important text extracted from the policy.',
            ]);

        $this->assertDatabaseHas('extracts', [
            'policy_document_id' => $this->document->id,
            'extract' => 'Some important text extracted from the policy.',
        ]);
    });

    it('stores the end page of an extract that crosses pages', function () {
        $this->actingAs($this->user)
            ->postJson('/extracts', [
                'policy_document_id' => $this->document->id,
                'page_number' => 9,
                'end_page_number' => 10,
                'extract' => 'Text from the end of page 9 and the start of page 10.',
                'start_offset' => 1900,
                'end_offset' => 40,
                'color' => 'yellow',
            ])
            ->assertCreated()
            ->assertJsonFragment(['page_number' => 9, 'end_page_number' => 10]);

        $this->assertDatabaseHas('extracts', [
            'policy_document_id' => $this->document->id,
            'page_number' => 9,
            'end_page_number' => 10,
            'end_offset' => 40,
        ]);
    });

    it('rejects an end page before the start page', function () {
        $this->actingAs($this->user)
            ->postJson('/extracts', [
                'policy_document_id' => $this->document->id,
                'page_number' => 9,
                'end_page_number' => 8,
                'extract' => 'Text',
                'start_offset' => 0,
                'end_offset' => 4,
                'color' => 'yellow',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('end_page_number');
    });

    it('stores an extract that runs over three pages', function () {
        $this->actingAs($this->user)
            ->postJson('/extracts', [
                'policy_document_id' => $this->document->id,
                'page_number' => 4,
                'end_page_number' => 6,
                'extract' => 'End of page 4, all of page 5, start of page 6.',
                'start_offset' => 1500,
                'end_offset' => 25,
                'color' => 'yellow',
            ])
            ->assertCreated();

        $extract = Extract::where('policy_document_id', $this->document->id)->firstOrFail();
        expect($extract->pageRange())->toBe('4–6')->and($extract->end_offset)->toBe(25);
    });

    it('allows a smaller end offset when the extract crosses pages, but not on a single page', function (?int $endPage, bool $valid) {
        $response = $this->actingAs($this->user)->postJson('/extracts', [
            'policy_document_id' => $this->document->id,
            'page_number' => 9,
            'end_page_number' => $endPage,
            'extract' => 'Text',
            'start_offset' => 500,
            'end_offset' => 40,
            'color' => 'yellow',
        ]);

        $valid ? $response->assertCreated() : $response->assertUnprocessable()->assertJsonValidationErrors('end_offset');
    })->with([
        'no end page' => [null, false],
        'end page equal to start page' => [9, false],
        'end page after start page' => [10, true],
    ]);

    it('rejects an end offset equal to the start offset on a single page, and a negative offset', function () {
        $base = ['policy_document_id' => $this->document->id, 'page_number' => 1, 'extract' => 'Text', 'color' => 'yellow'];

        $this->actingAs($this->user)->postJson('/extracts', $base + ['start_offset' => 7, 'end_offset' => 7])->assertJsonValidationErrors('end_offset');
        $this->actingAs($this->user)->postJson('/extracts', $base + ['start_offset' => -1, 'end_offset' => 7])->assertJsonValidationErrors('start_offset');
    });

    it('stores an end page equal to the start page as a single-page extract', function () {
        $this->actingAs($this->user)->postJson('/extracts', [
            'policy_document_id' => $this->document->id,
            'page_number' => 9,
            'end_page_number' => 9,
            'extract' => 'Text',
            'start_offset' => 0,
            'end_offset' => 4,
            'color' => 'yellow',
        ])->assertCreated();

        expect(Extract::firstOrFail()->end_page_number)->toBeNull();
    });

    it('rejects an end page the document does not have, when the document has pages', function () {
        PolicyDocumentPage::factory()->create(['policy_document_id' => $this->document->id, 'page_number' => 1]);
        PolicyDocumentPage::factory()->create(['policy_document_id' => $this->document->id, 'page_number' => 2]);
        $payload = ['policy_document_id' => $this->document->id, 'page_number' => 2, 'extract' => 'Text', 'start_offset' => 10, 'end_offset' => 3, 'color' => 'yellow'];

        $this->actingAs($this->user)->postJson('/extracts', $payload + ['end_page_number' => 3])
            ->assertUnprocessable()->assertJsonValidationErrors('end_page_number');
        $this->actingAs($this->user)->postJson('/extracts', ['page_number' => 1] + $payload + ['end_page_number' => 2])->assertCreated();
    });

    it('formats the page range of an extract', function () {
        $single = Extract::factory()->create(['policy_document_id' => $this->document->id, 'page_number' => 9]);
        $same = Extract::factory()->create(['policy_document_id' => $this->document->id, 'page_number' => 9, 'end_page_number' => 9]);
        $crossing = Extract::factory()->create(['policy_document_id' => $this->document->id, 'page_number' => 9, 'end_page_number' => 10]);

        expect($single->pageRange())->toBe('9')
            ->and($same->pageRange())->toBe('9')
            ->and($crossing->pageRange())->toBe('9–10')
            ->and($crossing->endPage())->toBe(10);
    });

    it('attaches priority actions to the new extract', function () {
        $priorityAction = PriorityAction::factory()->create(['assessment_id' => $this->assessment->id]);

        $response = $this->actingAs($this->user)
            ->postJson('/extracts', [
                'policy_document_id' => $this->document->id,
                'page_number' => 1,
                'extract' => 'Policy extract text',
                'start_offset' => 0,
                'end_offset' => 20,
                'color' => 'blue',
                'priority_actions' => [$priorityAction->id],
            ])
            ->assertCreated();

        $extractId = $response->json('id');
        $this->assertDatabaseHas('extract_priority_action', [
            'extract_id' => $extractId,
            'priority_action_id' => $priorityAction->id,
        ]);
    });

    it('returns 422 when policy_document_id is missing', function () {
        $this->actingAs($this->user)
            ->postJson('/extracts', [
                'page_number' => 1,
                'extract' => 'Some text',
                'start_offset' => 0,
                'end_offset' => 10,
                'color' => 'blue',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['policy_document_id']);
    });

    it('returns 422 when policy_document_id does not exist', function () {
        $this->actingAs($this->user)
            ->postJson('/extracts', [
                'policy_document_id' => 99999,
                'page_number' => 1,
                'extract' => 'Some text',
                'start_offset' => 0,
                'end_offset' => 10,
                'color' => 'blue',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['policy_document_id']);
    });

    it('returns 422 when page_number is missing', function () {
        $this->actingAs($this->user)
            ->postJson('/extracts', [
                'policy_document_id' => $this->document->id,
                'extract' => 'Some text',
                'start_offset' => 0,
                'end_offset' => 10,
                'color' => 'blue',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['page_number']);
    });

    it('returns 422 when page_number is less than 1', function () {
        $this->actingAs($this->user)
            ->postJson('/extracts', [
                'policy_document_id' => $this->document->id,
                'page_number' => 0,
                'extract' => 'Some text',
                'start_offset' => 0,
                'end_offset' => 10,
                'color' => 'blue',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['page_number']);
    });

    it('returns 422 when extract text is missing', function () {
        $this->actingAs($this->user)
            ->postJson('/extracts', [
                'policy_document_id' => $this->document->id,
                'page_number' => 1,
                'start_offset' => 0,
                'end_offset' => 10,
                'color' => 'blue',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['extract']);
    });

    it('returns 422 when start_offset is missing', function () {
        $this->actingAs($this->user)
            ->postJson('/extracts', [
                'policy_document_id' => $this->document->id,
                'page_number' => 1,
                'extract' => 'Some text',
                'end_offset' => 10,
                'color' => 'blue',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['start_offset']);
    });

    it('returns 422 when end_offset is missing', function () {
        $this->actingAs($this->user)
            ->postJson('/extracts', [
                'policy_document_id' => $this->document->id,
                'page_number' => 1,
                'extract' => 'Some text',
                'start_offset' => 0,
                'color' => 'blue',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['end_offset']);
    });

    it('returns 422 when color is missing', function () {
        $this->actingAs($this->user)
            ->postJson('/extracts', [
                'policy_document_id' => $this->document->id,
                'page_number' => 1,
                'extract' => 'Some text',
                'start_offset' => 0,
                'end_offset' => 10,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['color']);
    });

    it('stores a score for each priority action', function () {
        [$first, $second] = PriorityAction::factory()->count(2)->create(['assessment_id' => $this->assessment->id]);
        [$high, $low] = Score::factory()->count(2)->create();

        $response = $this->actingAs($this->user)
            ->postJson('/extracts', [
                'policy_document_id' => $this->document->id,
                'page_number' => 1,
                'extract' => 'Some text',
                'start_offset' => 0,
                'end_offset' => 10,
                'color' => 'blue',
                'priority_actions' => [$first->id, $second->id],
                'priority_action_scores' => [$first->id => $high->id, $second->id => $low->id],
            ])
            ->assertCreated();

        $this->assertDatabaseHas('extract_priority_action', ['extract_id' => $response->json('id'), 'priority_action_id' => $first->id, 'score_id' => $high->id]);
        $this->assertDatabaseHas('extract_priority_action', ['extract_id' => $response->json('id'), 'priority_action_id' => $second->id, 'score_id' => $low->id]);
    });

    it('accepts a priority action with no score', function () {
        $action = PriorityAction::factory()->create(['assessment_id' => $this->assessment->id]);

        $this->actingAs($this->user)
            ->postJson('/extracts', [
                'policy_document_id' => $this->document->id,
                'page_number' => 1,
                'extract' => 'Some text',
                'start_offset' => 0,
                'end_offset' => 10,
                'color' => 'blue',
                'priority_actions' => [$action->id],
                'priority_action_scores' => [$action->id => null],
            ])
            ->assertCreated();
    });

    it('returns 422 when a score does not exist', function () {
        $action = PriorityAction::factory()->create(['assessment_id' => $this->assessment->id]);

        $this->actingAs($this->user)
            ->postJson('/extracts', [
                'policy_document_id' => $this->document->id,
                'page_number' => 1,
                'extract' => 'Some text',
                'start_offset' => 0,
                'end_offset' => 10,
                'color' => 'blue',
                'priority_actions' => [$action->id],
                'priority_action_scores' => [$action->id => 99999],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['priority_action_scores.'.$action->id]);
    });

    it('rejects a score for a priority action the extract does not have', function () {
        [$linked, $other] = PriorityAction::factory()->count(2)->create(['assessment_id' => $this->assessment->id]);
        $score = Score::factory()->create();

        $this->actingAs($this->user)
            ->postJson('/extracts', [
                'policy_document_id' => $this->document->id,
                'page_number' => 1,
                'extract' => 'Some text',
                'start_offset' => 0,
                'end_offset' => 10,
                'color' => 'blue',
                'priority_actions' => [$linked->id],
                'priority_action_scores' => [$other->id => $score->id],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['priority_action_scores']);
    });

});

describe('PUT /extracts/{extract} scores', function () {

    it('changes the score of one priority action and keeps the others', function () {
        [$first, $second] = PriorityAction::factory()->count(2)->create(['assessment_id' => $this->assessment->id]);
        [$high, $low, $new] = Score::factory()->count(3)->create();
        $extract = Extract::factory()->create(['policy_document_id' => $this->document->id]);
        $extract->syncPriorityActions([$first->id, $second->id], [$first->id => $high->id, $second->id => $low->id]);

        $this->actingAs($this->user)
            ->putJson("/extracts/{$extract->id}", [
                'priority_actions' => [$first->id, $second->id],
                'priority_action_scores' => [$first->id => $new->id, $second->id => $low->id],
            ])
            ->assertOk();

        expect($extract->fresh()->priorityActionScores())->toEqual([$first->id => $new->id, $second->id => $low->id]);
    });

    it('keeps existing scores when only the priority actions are sent', function () {
        [$first, $second] = PriorityAction::factory()->count(2)->create(['assessment_id' => $this->assessment->id]);
        $score = Score::factory()->create();
        $extract = Extract::factory()->create(['policy_document_id' => $this->document->id]);
        $extract->syncPriorityActions([$first->id], [$first->id => $score->id]);

        $this->actingAs($this->user)
            ->putJson("/extracts/{$extract->id}", ['priority_actions' => [$first->id, $second->id]])
            ->assertOk();

        expect($extract->fresh()->priorityActionScores())->toEqual([$first->id => $score->id, $second->id => null]);
    });

    it('drops the score of a priority action that is removed', function () {
        [$first, $second] = PriorityAction::factory()->count(2)->create(['assessment_id' => $this->assessment->id]);
        $score = Score::factory()->create();
        $extract = Extract::factory()->create(['policy_document_id' => $this->document->id]);
        $extract->syncPriorityActions([$first->id, $second->id], [$first->id => $score->id, $second->id => $score->id]);

        $this->actingAs($this->user)
            ->putJson("/extracts/{$extract->id}", ['priority_actions' => [$first->id]])
            ->assertOk();

        expect($extract->fresh()->priorityActionScores())->toEqual([$first->id => $score->id]);
    });

    it('does not score a priority action twice', function () {
        $action = PriorityAction::factory()->create(['assessment_id' => $this->assessment->id]);
        $extract = Extract::factory()->create(['policy_document_id' => $this->document->id]);

        $this->actingAs($this->user)
            ->putJson("/extracts/{$extract->id}", ['priority_actions' => [$action->id, $action->id]])
            ->assertOk();

        expect($extract->fresh()->priorityActions)->toHaveCount(1);
    });

});

describe('PUT /extracts/{extract}', function () {

    it('updates the verified status', function () {
        $extract = Extract::factory()->create([
            'policy_document_id' => $this->document->id,
            'verified' => false,
        ]);

        $this->actingAs($this->user)
            ->putJson("/extracts/{$extract->id}", [
                'verified' => true,
                'priority_actions' => [],
            ])
            ->assertOk();

        expect($extract->fresh()->verified)->toBeTrue();
    });

    it('syncs priority actions on update', function () {
        $pa1 = PriorityAction::factory()->create(['assessment_id' => $this->assessment->id]);
        $pa2 = PriorityAction::factory()->create(['assessment_id' => $this->assessment->id]);
        $extract = Extract::factory()->create(['policy_document_id' => $this->document->id]);
        $extract->priorityActions()->attach($pa1->id);

        $this->actingAs($this->user)
            ->putJson("/extracts/{$extract->id}", [
                'priority_actions' => [$pa2->id],
            ])
            ->assertOk();

        expect($extract->fresh()->priorityActions->pluck('id')->toArray())->toBe([$pa2->id]);
    });

    it('detaches all priority actions when empty array is sent', function () {
        $pa = PriorityAction::factory()->create(['assessment_id' => $this->assessment->id]);
        $extract = Extract::factory()->create(['policy_document_id' => $this->document->id]);
        $extract->priorityActions()->attach($pa->id);

        $this->actingAs($this->user)
            ->putJson("/extracts/{$extract->id}", [
                'priority_actions' => [],
            ])
            ->assertOk();

        expect($extract->fresh()->priorityActions)->toHaveCount(0);
    });

    it('returns 404 for a non-existent extract', function () {
        $this->actingAs($this->user)
            ->putJson('/extracts/99999', [
                'priority_actions' => [],
            ])
            ->assertNotFound();
    });

});

describe('DELETE /extracts/{extract}', function () {

    it('soft deletes an extract', function () {
        $extract = Extract::factory()->create(['policy_document_id' => $this->document->id]);

        $this->actingAs($this->user)
            ->deleteJson("/extracts/{$extract->id}")
            ->assertNoContent();

        $this->assertSoftDeleted('extracts', ['id' => $extract->id]);
    });

    it('returns 404 for a non-existent extract', function () {
        $this->actingAs($this->user)
            ->deleteJson('/extracts/99999')
            ->assertNotFound();
    });

    it('returns 404 for an already soft-deleted extract', function () {
        $extract = Extract::factory()->create(['policy_document_id' => $this->document->id]);
        $extract->delete();

        $this->actingAs($this->user)
            ->deleteJson("/extracts/{$extract->id}")
            ->assertNotFound();
    });

});

describe('authorization', function () {

    beforeEach(function () {
        $this->outsider = User::factory()->create();
    });

    it('forbids creating an extract on another assessment\'s document', function () {
        $this->actingAs($this->outsider)
            ->postJson('/extracts', [
                'policy_document_id' => $this->document->id,
                'page_number' => 1,
                'extract' => 'Some text',
                'start_offset' => 0,
                'end_offset' => 10,
                'color' => 'blue',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('extracts', 0);
    });

    it('forbids updating another assessment\'s extract', function () {
        $extract = Extract::factory()->create([
            'policy_document_id' => $this->document->id,
            'verified' => false,
        ]);

        $this->actingAs($this->outsider)
            ->putJson("/extracts/{$extract->id}", ['verified' => true])
            ->assertForbidden();

        expect($extract->fresh()->verified)->toBeFalse();
    });

    it('forbids deleting another assessment\'s extract', function () {
        $extract = Extract::factory()->create(['policy_document_id' => $this->document->id]);

        $this->actingAs($this->outsider)
            ->deleteJson("/extracts/{$extract->id}")
            ->assertForbidden();

        $this->assertNotSoftDeleted('extracts', ['id' => $extract->id]);
    });

    it('allows an admin who is not a member of the assessment', function () {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $extract = Extract::factory()->create(['policy_document_id' => $this->document->id]);

        $this->actingAs($admin)
            ->putJson("/extracts/{$extract->id}", ['verified' => true])
            ->assertOk();
    });

    it('requires a logged in user', function () {
        $this->postJson('/extracts', [])->assertUnauthorized();
    });

});

describe('PUT /extracts/{extract} without priority_actions', function () {

    it('leaves the priority actions unchanged', function () {
        $pa = PriorityAction::factory()->create(['assessment_id' => $this->assessment->id]);
        $extract = Extract::factory()->create(['policy_document_id' => $this->document->id]);
        $extract->priorityActions()->attach($pa->id);

        $this->actingAs($this->user)
            ->putJson("/extracts/{$extract->id}", ['verified' => true])
            ->assertOk();

        expect($extract->fresh()->verified)->toBeTrue()
            ->and($extract->fresh()->priorityActions->pluck('id')->all())->toBe([$pa->id]);
    });

});
