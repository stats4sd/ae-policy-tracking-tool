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
            ])
            ->assertCreated();

        $extract = Extract::where('policy_document_id', $this->document->id)->firstOrFail();
        expect($extract->page_range)->toBe('4–6')->and($extract->end_offset)->toBe(25);
    });

    it('allows a smaller end offset when the extract crosses pages, but not on a single page', function (?int $endPage, bool $valid) {
        $response = $this->actingAs($this->user)->postJson('/extracts', [
            'policy_document_id' => $this->document->id,
            'page_number' => 9,
            'end_page_number' => $endPage,
            'extract' => 'Text',
            'start_offset' => 500,
            'end_offset' => 40,
        ]);

        $valid ? $response->assertCreated() : $response->assertUnprocessable()->assertJsonValidationErrors('end_offset');
    })->with([
        'no end page' => [null, false],
        'end page equal to start page' => [9, false],
        'end page after start page' => [10, true],
    ]);

    it('rejects an end offset equal to the start offset on a single page, and a negative offset', function () {
        $base = ['policy_document_id' => $this->document->id, 'page_number' => 1, 'extract' => 'Text'];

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
        ])->assertCreated();

        expect(Extract::firstOrFail()->end_page_number)->toBeNull();
    });

    it('rejects an end page the document does not have, when the document has pages', function () {
        PolicyDocumentPage::factory()->create(['policy_document_id' => $this->document->id, 'page_number' => 1]);
        PolicyDocumentPage::factory()->create(['policy_document_id' => $this->document->id, 'page_number' => 2]);
        $payload = ['policy_document_id' => $this->document->id, 'page_number' => 2, 'extract' => 'Text', 'start_offset' => 10, 'end_offset' => 3];

        $this->actingAs($this->user)->postJson('/extracts', $payload + ['end_page_number' => 3])
            ->assertUnprocessable()->assertJsonValidationErrors('end_page_number');
        $this->actingAs($this->user)->postJson('/extracts', ['page_number' => 1] + $payload + ['end_page_number' => 2])->assertCreated();
    });

    it('formats the page range of an extract', function () {
        $single = Extract::factory()->create(['policy_document_id' => $this->document->id, 'page_number' => 9]);
        $same = Extract::factory()->create(['policy_document_id' => $this->document->id, 'page_number' => 9, 'end_page_number' => 9]);
        $crossing = Extract::factory()->create(['policy_document_id' => $this->document->id, 'page_number' => 9, 'end_page_number' => 10]);

        expect($single->page_range)->toBe('9')
            ->and($same->page_range)->toBe('9')
            ->and($crossing->page_range)->toBe('9–10')
            ->and($crossing->end_page)->toBe(10);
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
                'priority_actions' => [['priority_action_id' => $priorityAction->id]],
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
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['end_offset']);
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
                'priority_actions' => [
                    ['priority_action_id' => $first->id, 'score_id' => $high->id],
                    ['priority_action_id' => $second->id, 'score_id' => $low->id],
                ],
            ])
            ->assertCreated();

        // the response lists each priority action with its own score, in priority action id order
        expect($response->json('priority_actions'))->toEqualCanonicalizing([
            ['priority_action_id' => $first->id, 'score_id' => $high->id],
            ['priority_action_id' => $second->id, 'score_id' => $low->id],
        ]);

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
                'priority_actions' => [['priority_action_id' => $action->id, 'score_id' => null]],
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
                'priority_actions' => [['priority_action_id' => $action->id, 'score_id' => 99999]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['priority_actions.0.score_id']);
    });

    it('rejects a priority action of another assessment', function () {
        $foreign = PriorityAction::factory()->create();

        $this->actingAs($this->user)
            ->postJson('/extracts', [
                'policy_document_id' => $this->document->id,
                'page_number' => 1,
                'extract' => 'Some text',
                'start_offset' => 0,
                'end_offset' => 10,
                'priority_actions' => [['priority_action_id' => $foreign->id]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['priority_actions.0.priority_action_id']);
    });

    it('rejects the same priority action twice', function () {
        $action = PriorityAction::factory()->create(['assessment_id' => $this->assessment->id]);

        $this->actingAs($this->user)
            ->postJson('/extracts', [
                'policy_document_id' => $this->document->id,
                'page_number' => 1,
                'extract' => 'Some text',
                'start_offset' => 0,
                'end_offset' => 10,
                'priority_actions' => [
                    ['priority_action_id' => $action->id],
                    ['priority_action_id' => $action->id],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['priority_actions.0.priority_action_id']);
    });

});

describe('PUT /extracts/{extract} scores', function () {

    it('changes the score of one priority action and keeps the others', function () {
        [$first, $second] = PriorityAction::factory()->count(2)->create(['assessment_id' => $this->assessment->id]);
        [$high, $low, $new] = Score::factory()->count(3)->create();
        $extract = Extract::factory()->create(['policy_document_id' => $this->document->id]);
        $extract->syncPriorityActions([
            ['priority_action_id' => $first->id, 'score_id' => $high->id],
            ['priority_action_id' => $second->id, 'score_id' => $low->id],
        ]);

        $this->actingAs($this->user)
            ->putJson("/extracts/{$extract->id}", [
                'priority_actions' => [
                    ['priority_action_id' => $first->id, 'score_id' => $new->id],
                    ['priority_action_id' => $second->id, 'score_id' => $low->id],
                ],
            ])
            ->assertOk();

        expect($extract->fresh()->priorityActions->pluck('pivot.score_id', 'id')->all())->toEqual([$first->id => $new->id, $second->id => $low->id]);
    });

    it('clears the score of a priority action when score_id is null', function () {
        $action = PriorityAction::factory()->create(['assessment_id' => $this->assessment->id]);
        $score = Score::factory()->create();
        $extract = Extract::factory()->create(['policy_document_id' => $this->document->id]);
        $extract->syncPriorityActions([['priority_action_id' => $action->id, 'score_id' => $score->id]]);

        $this->actingAs($this->user)
            ->putJson("/extracts/{$extract->id}", [
                'priority_actions' => [['priority_action_id' => $action->id, 'score_id' => null]],
            ])
            ->assertOk()
            ->assertJsonPath('priority_actions.0.score_id', null);

        expect($extract->fresh()->priorityActions->pluck('pivot.score_id', 'id')->all())->toBe([$action->id => null]);
    });

    it('drops a priority action and its score when it is left out', function () {
        [$first, $second] = PriorityAction::factory()->count(2)->create(['assessment_id' => $this->assessment->id]);
        $score = Score::factory()->create();
        $extract = Extract::factory()->create(['policy_document_id' => $this->document->id]);
        $extract->syncPriorityActions([
            ['priority_action_id' => $first->id, 'score_id' => $score->id],
            ['priority_action_id' => $second->id, 'score_id' => $score->id],
        ]);

        $this->actingAs($this->user)
            ->putJson("/extracts/{$extract->id}", [
                'priority_actions' => [['priority_action_id' => $first->id, 'score_id' => $score->id]],
            ])
            ->assertOk();

        expect($extract->fresh()->priorityActions->pluck('pivot.score_id', 'id')->all())->toEqual([$first->id => $score->id]);
    });

    it('keeps priority actions and scores when the request does not include them', function () {
        $action = PriorityAction::factory()->create(['assessment_id' => $this->assessment->id]);
        $score = Score::factory()->create();
        $extract = Extract::factory()->create(['policy_document_id' => $this->document->id]);
        $extract->syncPriorityActions([['priority_action_id' => $action->id, 'score_id' => $score->id]]);

        $this->actingAs($this->user)
            ->putJson("/extracts/{$extract->id}", ['verified' => true])
            ->assertOk();

        expect($extract->fresh()->priorityActions->pluck('pivot.score_id', 'id')->all())->toEqual([$action->id => $score->id]);
    });

    it('does not accept a priority action twice', function () {
        $action = PriorityAction::factory()->create(['assessment_id' => $this->assessment->id]);
        $extract = Extract::factory()->create(['policy_document_id' => $this->document->id]);

        $this->actingAs($this->user)
            ->putJson("/extracts/{$extract->id}", [
                'priority_actions' => [
                    ['priority_action_id' => $action->id],
                    ['priority_action_id' => $action->id],
                ],
            ])
            ->assertUnprocessable();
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
                'priority_actions' => [['priority_action_id' => $pa2->id]],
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

describe('extract JSON', function () {
    it('changes the verified colour when an extract is verified, and keeps it on reload', function () {
        $extract = Extract::factory()->automatic()->create(['policy_document_id' => $this->document->id]);
        $extractsUrl = "/policy-documents/{$this->document->id}/extracts";

        $this->actingAs($this->user)
            ->getJson($extractsUrl)
            ->assertOk()
            ->assertJsonPath('0.verified_colour', 'lightblue');

        $this->putJson("/extracts/{$extract->id}", ['verified' => true])
            ->assertOk()
            ->assertJsonPath('verified_colour', 'yellow');

        $this->getJson($extractsUrl)
            ->assertOk()
            ->assertJsonPath('0.verified_colour', 'yellow');
    });
});

it('exposes a label attribute on scores', function () {
    expect(Score::make(['name' => 'Constraint', 'score' => null])->label)->toBe('Constraint')
        ->and(Score::make(['name' => 'Good', 'score' => 2])->label)->toBe('(2) Good');
});
