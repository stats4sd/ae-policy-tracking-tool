<?php

use App\Enums\ScoreGroup;
use App\Models\Assessment;
use App\Models\Extract;
use App\Models\PolicyDocument;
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
        $priorityAction = PriorityAction::factory()->create();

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

    it('accepts a null score_id', function () {
        $this->actingAs($this->user)
            ->postJson('/extracts', [
                'policy_document_id' => $this->document->id,
                'page_number' => 1,
                'extract' => 'Some text',
                'start_offset' => 0,
                'end_offset' => 10,
                'color' => 'blue',
                'score_id' => null,
            ])
            ->assertCreated();
    });

    it('returns 422 when score_id is provided but does not exist', function () {
        $this->actingAs($this->user)
            ->postJson('/extracts', [
                'policy_document_id' => $this->document->id,
                'page_number' => 1,
                'extract' => 'Some text',
                'start_offset' => 0,
                'end_offset' => 10,
                'color' => 'blue',
                'score_id' => 99999,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['score_id']);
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
        $pa1 = PriorityAction::factory()->create();
        $pa2 = PriorityAction::factory()->create();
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
        $pa = PriorityAction::factory()->create();
        $extract = Extract::factory()->create(['policy_document_id' => $this->document->id]);
        $extract->priorityActions()->attach($pa->id);

        $this->actingAs($this->user)
            ->putJson("/extracts/{$extract->id}", [
                'priority_actions' => [],
            ])
            ->assertOk();

        expect($extract->fresh()->priorityActions)->toHaveCount(0);
    });

    it('clears the score when score_id is null', function () {
        $extract = Extract::factory()->create([
            'policy_document_id' => $this->document->id,
            'score_id' => Score::factory(),
        ]);

        $this->actingAs($this->user)
            ->putJson("/extracts/{$extract->id}", ['score_id' => null])
            ->assertOk()
            ->assertJsonPath('score_id', null)
            ->assertJsonPath('score_group', null);

        expect($extract->fresh()->score_id)->toBeNull();
    });

    it('leaves the score unchanged when score_id is not sent', function () {
        $score = Score::factory()->create();
        $extract = Extract::factory()->create([
            'policy_document_id' => $this->document->id,
            'score_id' => $score->id,
        ]);

        $this->actingAs($this->user)
            ->putJson("/extracts/{$extract->id}", ['verified' => true])
            ->assertOk();

        expect($extract->fresh()->score_id)->toBe($score->id);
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
        $pa = PriorityAction::factory()->create();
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
    it('includes the score group when creating and updating an extract', function () {
        $score = Score::factory()->create(['group' => ScoreGroup::GoingBeyond]);

        $id = $this->actingAs($this->user)
            ->postJson('/extracts', [
                'policy_document_id' => $this->document->id,
                'page_number' => 1,
                'extract' => 'Text',
                'start_offset' => 0,
                'end_offset' => 4,
                'color' => 'yellow',
                'score_id' => $score->id,
            ])
            ->assertCreated()
            ->assertJsonPath('score_group', $score->group->value)
            ->json('id');

        $this->putJson("/extracts/{$id}", ['verified' => true, 'score_id' => $score->id])
            ->assertOk()
            ->assertJsonPath('score_group', $score->group->value);
    });
});

it('exposes a label attribute on scores', function () {
    expect(Score::make(['name' => 'Constraint', 'score' => null])->label)->toBe('Constraint')
        ->and(Score::make(['name' => 'Good', 'score' => 2])->label)->toBe('(2) Good');
});
