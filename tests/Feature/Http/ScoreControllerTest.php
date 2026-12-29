<?php

use App\Models\Score;
use App\Models\User;

describe('GET /scores', function () {

    it('returns the scores with the fields the document viewer reads', function () {
        $score = Score::factory()->create(['name' => 'Nominal', 'score' => 1]);

        $this->actingAs(User::factory()->create())
            ->getJson('/scores')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonFragment(['id' => $score->id, 'name' => 'Nominal', 'score' => 1]);
    });

    it('requires authentication', function () {
        $this->getJson('/scores')
            ->assertUnauthorized();
    });

});
