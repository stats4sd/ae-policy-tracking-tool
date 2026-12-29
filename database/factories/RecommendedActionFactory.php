<?php

namespace Database\Factories;

use App\Enums\OpeningType;
use App\Models\Assessment;
use App\Models\RecommendedAction;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RecommendedAction>
 */
class RecommendedActionFactory extends Factory
{
    protected $model = RecommendedAction::class;

    public function definition(): array
    {
        return [
            'assessment_id' => Assessment::factory(),
            'opening_type' => fake()->randomElement(OpeningType::cases()),
            'title' => fake()->sentence(8),
            'description' => fake()->paragraph(),
            'sort_order' => 0,
        ];
    }
}
