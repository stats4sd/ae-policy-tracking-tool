<?php

use App\Enums\ScoreGroup;
use App\Models\Extract;
use App\Models\PriorityAction;
use App\Models\Score;
use Database\Seeders\ScoresTableSeeder;

it('loads nine scores and Constraint', function () {
    $this->seed(ScoresTableSeeder::class);

    expect(Score::count())->toBe(10)
        ->and(Score::whereNotNull('score')->pluck('score')->sort()->values()->all())
        ->toBe([-4, -3, -2, -1, 1, 2, 3, 4, 5]);

    $constraint = Score::where('name', 'Constraint')->first();
    expect($constraint->score)->toBeNull()
        ->and($constraint->group)->toBe(ScoreGroup::Constraint);

    expect(Score::where('score', 5)->first()->group)->toBe(ScoreGroup::GoingBeyond)
        ->and(Score::where('score', -3)->first()->group)->toBe(ScoreGroup::PerverseIncentive)
        ->and(Score::where('score', 2)->first()->group)->toBe(ScoreGroup::Alignment);
});

it('replaces old scores and clears them from extracts', function () {
    $old = Score::factory()->create(['name' => 'Old scheme', 'score' => 0]);
    $action = PriorityAction::factory()->create();
    $extract = Extract::factory()->create();
    $extract->syncPriorityActions([['priority_action_id' => $action->id, 'score_id' => $old->id]]);

    $this->seed(ScoresTableSeeder::class);

    expect(Score::where('name', 'Old scheme')->exists())->toBeFalse()
        ->and($extract->fresh()->priorityActions->pluck('pivot.score_id', 'id')->all())->toEqual([$action->id => null])
        ->and($extract->fresh()->priorityActions)->toHaveCount(1);
});

it('can run twice without duplicating rows', function () {
    $this->seed(ScoresTableSeeder::class);
    $this->seed(ScoresTableSeeder::class);

    expect(Score::count())->toBe(10);
});
