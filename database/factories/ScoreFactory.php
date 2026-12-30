<?php

namespace Database\Factories;

use App\Enums\ScoreGroup;
use App\Models\Score;
use Illuminate\Database\Eloquent\Factories\Factory;

class ScoreFactory extends Factory
{
    protected $model = Score::class;

    public function definition(): array
    {
        return [
            'name' => fake()->word(),
            'score' => fake()->numberBetween(1, 4),
            'group' => ScoreGroup::Alignment,
        ];
    }
}
